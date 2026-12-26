<?php
/**
 * RoleRules: who gets a collected view (SPEC F11).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\HookWatcher;
use Performant\AdminNoticesManager\Plugin;
use Performant\AdminNoticesManager\RoleRules;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use Performant\AdminNoticesManager\SourceResolver;
use Performant\AdminNoticesManager\Store;
use RuntimeException;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/notice-lab.php';

/**
 * Covers RoleRules and its place in Plugin::start_capture().
 */
class RoleRulesTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		ShowAll::reset();
		SourceResolver::reset_cache();
		$_GET = array();
		$this->ticked( array( 'administrator', 'editor', 'author' ) );
		perfnotices_lab_install( array( 'fixture-notice-info' ) );
		set_current_screen( 'dashboard' );
	}

	public function tear_down() {
		perfnotices_lab_remove();
		ShowAll::reset();
		parent::tear_down();
	}

	private function ticked( array $roles ) {
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'capture_roles' => $roles ) ) );
	}

	private function user( $role ) {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $id );
		return $id;
	}

	/**
	 * One admin request: start_capture as the plugin does, then the notice hooks.
	 *
	 * @return string What the notice hooks printed.
	 */
	private function request() {
		foreach ( HookWatcher::HOOKS as $hook ) {
			remove_all_actions( $hook );
		}
		remove_all_actions( 'all_admin_notices' );
		perfnotices_lab_load( array( 'fixture-notice-info' ) );
		Plugin::start_capture();
		ob_start();
		try {
			foreach ( HookWatcher::HOOKS as $hook ) {
				do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core's notice hooks.
			}
		} catch ( RuntimeException $e ) {
			unset( $e );
		} finally {
			$out = ob_get_clean();
		}
		return $out;
	}

	public function test_ticked_editor_is_collected() {
		$id  = $this->user( 'editor' );
		$out = $this->request();
		$this->assertStringNotContainsString( 'Fixture info notice', $out );
		$this->assertSame( 1, ( new Store() )->count( $id ) );
	}

	public function test_unticked_editor_sees_notices_in_place_and_nothing_is_stored() {
		$this->ticked( array( 'administrator' ) );
		$id  = $this->user( 'editor' );
		$out = $this->request();
		$this->assertStringContainsString( 'Fixture info notice', $out );
		$this->assertSame( '', (string) get_user_meta( $id, 'perfnotices_held', true ) );
		$this->assertSame( 0, ( new Store() )->count( $id ) );
	}

	public function test_any_ticked_role_wins() {
		$this->ticked( array( 'author' ) );
		$id = self::factory()->user->create( array( 'role' => 'editor' ) );
		( new \WP_User( $id ) )->add_role( 'author' );
		wp_set_current_user( $id );
		$this->request();
		$this->assertSame( 1, ( new Store() )->count( $id ) );
	}

	public function test_administrator_is_always_on() {
		$this->ticked( array( 'editor' ) );
		$this->assertTrue( RoleRules::collects_for( $this->user( 'administrator' ) ) );
		$this->ticked( array( 'administrator' ) );
		$this->assertTrue( RoleRules::collects_for( $this->user( 'administrator' ) ) );
	}

	public function test_unknown_role_is_ignored() {
		$this->ticked( array( 'administrator', 'no-such-role' ) );
		$this->assertFalse( RoleRules::collects_for( $this->user( 'editor' ) ) );
		$this->assertTrue( RoleRules::collects_for( $this->user( 'administrator' ) ) );
	}

	public function test_user_without_a_role_is_on() {
		$this->ticked( array( 'administrator' ) );
		$id = self::factory()->user->create( array( 'role' => '' ) );
		$this->assertTrue( RoleRules::collects_for( $id ) );
	}

	public function test_held_list_survives_unticking() {
		$id = $this->user( 'editor' );
		$this->request();
		$store = new Store();
		$this->assertSame( 1, $store->count( $id ) );

		$this->ticked( array( 'administrator' ) );
		$out = $this->request();
		$this->assertStringContainsString( 'Fixture info notice', $out );
		$held = array_values( $store->held( $id ) );
		$this->assertCount( 1, $held );

		$this->assertTrue( true === $store->dismiss( $id, $held[0]['id'] ) );
		$this->assertSame( 0, $store->count( $id ) );
		$this->assertTrue( $store->restore( $id, $held[0]['hash'] ) );
		$this->assertSame( 1, $store->count( $id ) );
	}

	public function test_filter_non_bool_is_ignored_and_false_turns_collection_off() {
		$id = $this->user( 'editor' );
		add_filter( 'perfnotices_capture_for_user', fn() => 'yes' );
		$this->assertTrue( RoleRules::collects_for( $id ) );
		remove_all_filters( 'perfnotices_capture_for_user' );

		$seen = array();
		add_filter(
			'perfnotices_capture_for_user',
			function ( $on, $user_id ) use ( &$seen ) {
				$seen = array( $on, $user_id );
				return false;
			},
			10,
			2
		);
		$this->assertFalse( RoleRules::collects_for( $id ) );
		$this->assertSame( array( true, $id ), $seen );
		$this->assertFalse( RoleRules::collects_for( $this->user( 'administrator' ) ) );
	}
}
