<?php
/**
 * DismissHandler: Dismiss and Restore through admin-post.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\DismissHandler;
use Performant\AdminNoticesManager\Store;
use RuntimeException;
use WPDieException;
use WP_UnitTestCase;

/**
 * Covers the two handlers: nonce, user scope, input checks and the redirect.
 */
class DismissHandlerTest extends WP_UnitTestCase {

	/**
	 * Where the last handler call redirected.
	 *
	 * @var string
	 */
	private $location = '';

	public function set_up() {
		parent::set_up();
		$_POST    = array();
		$_REQUEST = array();
		add_filter(
			'wp_redirect',
			function ( $location ) {
				$this->location = $location;
				throw new RuntimeException( 'redirect' );
			}
		);
	}

	public function tear_down() {
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	private function notice( $text ) {
		$hash = hash( 'sha256', $text );
		return array(
			'id'         => substr( $hash, 0, 12 ),
			'hash'       => $hash,
			'source'     => array(
				'kind' => 'plugin',
				'slug' => 'x',
			),
			'type'       => 'info',
			'markup'     => '<div class="notice"><p>' . $text . '</p></div>',
			'url'        => 'index.php',
			'first_seen' => 100,
			'truncated'  => false,
		);
	}

	private function hold( $user_id, array $notice, $is_global = false ) {
		global $wpdb;
		$key = $is_global ? Store::HELD : $wpdb->get_blog_prefix() . Store::HELD;
		update_user_meta(
			$user_id,
			$key,
			array(
				'notices' => array( $notice['id'] => $notice ),
				'dropped' => 0,
				'archive' => array(),
				'seen'    => array(),
			)
		);
	}

	private function user( $role = 'administrator' ) {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $id );
		return $id;
	}

	private function post( $method, $action, array $fields, $nonce = true ) {
		$_POST    = $fields;
		$_REQUEST = $fields;
		if ( $nonce ) {
			$token                = wp_create_nonce( $action );
			$_POST['_wpnonce']    = $token; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Building the request.
			$_REQUEST['_wpnonce'] = $token;
		}
		$this->location = '';
		try {
			( new DismissHandler() )->$method();
		} catch ( RuntimeException $e ) {
			unset( $e );
		}
		return $this->location;
	}

	public function test_dismiss_removes_the_notice_and_redirects() {
		$user   = $this->user();
		$notice = $this->notice( 'one' );
		$this->hold( $user, $notice );

		$to = $this->post( 'dismiss', 'perfnotices_dismiss', array( 'id' => $notice['id'] ) );

		$this->assertSame( 0, ( new Store() )->count( $user ) );
		$this->assertArrayHasKey( $notice['hash'], ( new Store() )->dismissed( $user ) );
		$this->assertStringContainsString( 'perfnotices_done=dismissed', $to );
	}

	public function test_a_bad_nonce_dies() {
		$user   = $this->user();
		$notice = $this->notice( 'one' );
		$this->hold( $user, $notice );

		$this->expectException( WPDieException::class );
		try {
			$this->post( 'dismiss', 'perfnotices_dismiss', array( 'id' => $notice['id'] ), false );
		} finally {
			$this->assertSame( 1, ( new Store() )->count( $user ) );
		}
	}

	public function test_malformed_or_unknown_id_changes_nothing() {
		$user   = $this->user();
		$notice = $this->notice( 'one' );
		$this->hold( $user, $notice );

		foreach ( array( 'nonsense', str_repeat( 'a', 12 ), '' ) as $id ) {
			$to = $this->post( 'dismiss', 'perfnotices_dismiss', array( 'id' => $id ) );
			$this->assertStringContainsString( 'perfnotices_done=missing', $to );
		}
		$this->assertSame( 1, ( new Store() )->count( $user ) );
	}

	public function test_an_editor_cannot_touch_another_users_notice() {
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$notice = $this->notice( 'admin only' );
		$this->hold( $admin, $notice );
		$this->user( 'editor' );

		$to = $this->post( 'dismiss', 'perfnotices_dismiss', array( 'id' => $notice['id'] ) );

		$this->assertStringContainsString( 'perfnotices_done=missing', $to );
		$this->assertSame( 1, ( new Store() )->count( $admin ) );
	}

	public function test_restore_puts_the_notice_back() {
		$user   = $this->user();
		$notice = $this->notice( 'one' );
		$this->hold( $user, $notice );
		( new Store() )->dismiss( $user, $notice['id'] );

		$to = $this->post( 'restore', 'perfnotices_restore', array( 'hash' => $notice['hash'] ) );

		$this->assertSame( 1, ( new Store() )->count( $user ) );
		$this->assertArrayNotHasKey( $notice['hash'], ( new Store() )->dismissed( $user ) );
		$this->assertStringContainsString( 'perfnotices_done=restored', $to );
	}

	public function test_global_scope_changes_the_global_list_only() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Global and site lists differ only on multisite.' );
		}
		global $wpdb;
		$user   = $this->user();
		$notice = $this->notice( 'one' );
		$this->hold( $user, $notice, true );
		$this->hold( $user, $notice, false );

		$fields = array(
			'id'    => $notice['id'],
			'scope' => 'global',
		);
		$this->post( 'dismiss', 'perfnotices_dismiss', $fields );

		$global = get_user_meta( $user, Store::HELD, true );
		$site   = get_user_meta( $user, $wpdb->get_blog_prefix() . Store::HELD, true );
		$this->assertArrayNotHasKey( $notice['id'], $global['notices'] );
		$this->assertArrayHasKey( $notice['id'], $site['notices'] );
	}

	/**
	 * Both lists of the current site, serialised so a refusal can be shown byte for byte.
	 *
	 * @param int $user_id User.
	 */
	private function lists( $user_id ) {
		global $wpdb;
		return serialize( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Comparing stored data in a test; never unserialised.
			array(
				get_user_meta( $user_id, $wpdb->get_blog_prefix() . Store::HELD, true ),
				get_user_meta( $user_id, $wpdb->get_blog_prefix() . Store::DISMISSED, true ),
			)
		);
	}

	public function test_restore_with_a_bad_nonce_dies_and_changes_nothing() {
		$user   = $this->user();
		$notice = $this->notice( 'one' );
		$this->hold( $user, $notice );
		( new Store() )->dismiss( $user, $notice['id'] );
		$before = $this->lists( $user );

		$this->expectException( WPDieException::class );
		try {
			$this->post( 'restore', 'perfnotices_restore', array( 'hash' => $notice['hash'] ), false );
		} finally {
			$this->assertSame( $before, $this->lists( $user ) );
		}
	}

	public function test_restore_by_a_user_without_read_dies_and_changes_nothing() {
		$user = self::factory()->user->create( array( 'role' => '' ) );
		wp_set_current_user( $user );
		$this->assertFalse( user_can( $user, 'read' ), 'The test user must lack read.' );
		$notice = $this->notice( 'one' );
		$this->hold( $user, $notice );
		( new Store() )->dismiss( $user, $notice['id'] );
		$before = $this->lists( $user );

		$this->expectException( WPDieException::class );
		try {
			$this->post( 'restore', 'perfnotices_restore', array( 'hash' => $notice['hash'] ) );
		} finally {
			$this->assertSame( $before, $this->lists( $user ) );
		}
	}

	public function test_restore_aimed_at_another_users_hash_changes_only_the_current_user() {
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$notice = $this->notice( 'admin only' );
		$this->hold( $admin, $notice );
		( new Store() )->dismiss( $admin, $notice['id'] );
		$admin_before = $this->lists( $admin );
		$this->user( 'editor' );
		$editor_before = $this->lists( get_current_user_id() );

		$to = $this->post( 'restore', 'perfnotices_restore', array( 'hash' => $notice['hash'] ) );

		$this->assertStringContainsString( 'perfnotices_done=missing', $to );
		$this->assertSame( $admin_before, $this->lists( $admin ) );
		$this->assertSame( $editor_before, $this->lists( get_current_user_id() ) );
	}
}
