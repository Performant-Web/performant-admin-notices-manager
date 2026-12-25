<?php
/**
 * Privacy: personal-data exporter, eraser and policy text (SPEC §13, CORE C13).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Privacy;
use Performant\AdminNoticesManager\Store;
use WP_Privacy_Policy_Content;
use WP_UnitTestCase;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Firing core's hooks to exercise the component.

/**
 * Covers Privacy with held lists written straight into user meta.
 */
class PrivacyTest extends WP_UnitTestCase {

	private function entry( string $text, int $first_seen ): array {
		$hash = hash( 'sha256', $text );
		return array(
			'id'         => substr( $hash, 0, 12 ),
			'hash'       => $hash,
			'source'     => array(
				'kind' => 'plugin',
				'slug' => 'some-plugin',
			),
			'type'       => 'info',
			'markup'     => '<div class="notice notice-info"><p>' . $text . "</p>\n\n</div>",
			'url'        => 'index.php',
			'first_seen' => $first_seen,
			'truncated'  => false,
		);
	}

	/**
	 * Write a held list with the given notices and one archived (dismissed) notice, plus its dismissed list.
	 *
	 * @param int      $user_id User.
	 * @param string   $prefix  Key prefix ('' for the global form).
	 * @param string[] $texts   Held notice texts.
	 */
	private function seed( int $user_id, string $prefix, array $texts ): void {
		$notices = array();
		foreach ( $texts as $i => $text ) {
			$entry                   = $this->entry( $text, 1000 + $i );
			$notices[ $entry['id'] ] = $entry;
		}
		$gone = $this->entry( 'Dismissed on ' . ( '' === $prefix ? 'global' : $prefix ), 900 );
		update_user_meta(
			$user_id,
			$prefix . Store::HELD,
			array(
				'notices' => $notices,
				'dropped' => 0,
				'archive' => array( $gone['hash'] => $gone ),
				'seen'    => array(),
			)
		);
		update_user_meta( $user_id, $prefix . Store::DISMISSED, array( $gone['hash'] => time() ) );
	}

	private function site_prefix(): string {
		global $wpdb;
		return $wpdb->get_blog_prefix();
	}

	private function texts( array $items ): array {
		$out = array();
		foreach ( $items as $item ) {
			$fields = array_column( $item['data'], 'value', 'name' );
			$out[ $fields['Status'] . ': ' . $fields['Text'] ] = $item['group_id'];
		}
		return $out;
	}

	public function test_exporter_and_eraser_are_registered() {
		( new Privacy() )->register();

		$this->assertArrayHasKey( 'perfnotices', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( 'perfnotices', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
	}

	public function test_export_lists_held_and_archived_notices_with_their_text() {
		$user = self::factory()->user->create_and_get();
		$this->seed( $user->ID, $this->site_prefix(), array( 'Contact someone@example.test now', 'Update &amp; go' ) );

		$result = ( new Privacy() )->export( $user->user_email, 1 );

		$this->assertTrue( $result['done'] );
		$this->assertCount( 3, $result['data'] );
		$dismissed = 'Recently dismissed: Dismissed on ' . $this->site_prefix();
		$this->assertSame(
			array(
				'Held: Contact someone@example.test now' => 'perfnotices',
				'Held: Update & go'                      => 'perfnotices',
				$dismissed                               => 'perfnotices',
			),
			$this->texts( $result['data'] )
		);
		$fields = array_column( $result['data'][0]['data'], 'value', 'name' );
		$this->assertSame( array( 'Source', 'Type', 'First seen', 'Status', 'Screen', 'Text' ), array_keys( $fields ) );
		$this->assertSame( 'index.php', $fields['Screen'] );
		$this->assertSame( 3, count( array_unique( array_column( $result['data'], 'item_id' ) ) ) );
	}

	public function test_export_for_a_user_without_data_is_empty_and_done() {
		$user = self::factory()->user->create_and_get();

		$this->assertSame(
			array(
				'data' => array(),
				'done' => true,
			),
			( new Privacy() )->export( $user->user_email, 1 )
		);
		$this->assertTrue( ( new Privacy() )->export( 'nobody@example.test', 1 )['done'] );
	}

	public function test_eraser_removes_only_that_users_lists_once() {
		$user  = self::factory()->user->create_and_get();
		$other = self::factory()->user->create();
		$this->seed( $user->ID, $this->site_prefix(), array( 'Mine' ) );
		$this->seed( $other, $this->site_prefix(), array( 'Theirs' ) );
		$privacy = new Privacy();

		$first  = $privacy->erase( $user->user_email );
		$second = $privacy->erase( $user->user_email );

		$this->assertSame(
			array(
				'items_removed'  => true,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			),
			$first
		);
		$this->assertFalse( $second['items_removed'] );
		$this->assertTrue( $second['done'] );
		$this->assertSame( '', get_user_meta( $user->ID, $this->site_prefix() . Store::HELD, true ) );
		$this->assertSame( '', get_user_meta( $user->ID, $this->site_prefix() . Store::DISMISSED, true ) );
		$this->assertNotEmpty( get_user_meta( $other, $this->site_prefix() . Store::HELD, true ) );
		$this->assertNotEmpty( get_user_meta( $other, $this->site_prefix() . Store::DISMISSED, true ) );
	}

	public function test_eraser_for_an_unknown_email_removes_nothing() {
		$result = ( new Privacy() )->erase( 'nobody@example.test' );

		$this->assertFalse( $result['items_removed'] );
		$this->assertTrue( $result['done'] );
	}

	/**
	 * Lists on two sites and the global one: each is a page of the export, and all are erased.
	 * The keys are the ones multisite writes ({base}{blog_id}_ for a second site); they're written directly, so this runs on both passes.
	 */
	public function test_lists_on_several_sites_and_the_global_one_are_exported_by_page_and_erased() {
		global $wpdb;
		$user     = self::factory()->user->create_and_get();
		$prefixes = array( '', $wpdb->base_prefix, $wpdb->base_prefix . '2_' );
		foreach ( $prefixes as $prefix ) {
			$this->seed( $user->ID, $prefix, array( 'Held on ' . ( '' === $prefix ? 'global' : $prefix ) ) );
		}
		$privacy = new Privacy();

		$seen = array();
		for ( $page = 1; $page <= 3; $page++ ) {
			$result = $privacy->export( $user->user_email, $page );
			$this->assertCount( 2, $result['data'], "page $page" );
			$this->assertSame( 3 === $page, $result['done'], "page $page" );
			$seen += $this->texts( $result['data'] );
		}
		foreach ( $prefixes as $prefix ) {
			$name = '' === $prefix ? 'global' : $prefix;
			$this->assertArrayHasKey( 'Held: Held on ' . $name, $seen );
			$this->assertArrayHasKey( 'Recently dismissed: Dismissed on ' . $name, $seen );
		}

		$this->assertTrue( $privacy->erase( $user->user_email )['items_removed'] );
		foreach ( $prefixes as $prefix ) {
			$this->assertSame( '', get_user_meta( $user->ID, $prefix . Store::HELD, true ), $prefix );
			$this->assertSame( '', get_user_meta( $user->ID, $prefix . Store::DISMISSED, true ), $prefix );
		}
	}

	public function test_policy_text_is_suggested_on_admin_init() {
		set_current_screen( 'dashboard' );
		remove_all_actions( 'admin_init' );
		add_action( 'admin_init', array( Privacy::class, 'add_policy_text' ) );

		do_action( 'admin_init' );

		if ( ! class_exists( WP_Privacy_Policy_Content::class ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		}
		$names = array_column( WP_Privacy_Policy_Content::get_suggested_policy_text(), 'plugin_name' );
		$this->assertContains( 'Performant Admin Notices Manager', $names );
	}
}
