<?php
/**
 * ShowAll: the ways to switch capture off.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use WP_UnitTestCase;

/**
 * Covers ShowAll.
 */
class ShowAllTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		update_option( Settings::OPTION, Settings::defaults() );
		unset( $_GET['perfnotices_show_all'] );
		ShowAll::reset();
	}

	public function tear_down() {
		unset( $_GET['perfnotices_show_all'] );
		ShowAll::reset();
		parent::tear_down();
	}

	public function test_none_gives_null() {
		$this->assertNull( ShowAll::reason() );
		$this->assertFalse( ShowAll::is_on() );
	}

	public function test_setting() {
		update_option(
			Settings::OPTION,
			array(
				'show_all'    => true,
				'keep_errors' => true,
				'keep_data'   => false,
			)
		);
		$this->assertSame( 'setting', ShowAll::reason() );
		$this->assertTrue( ShowAll::is_on() );
	}

	public function test_broken_settings() {
		delete_option( Settings::OPTION );
		$this->assertSame( 'settings_broken', ShowAll::reason() );
	}

	public function test_query_as_subscriber() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$_GET['perfnotices_show_all'] = '1';
		$this->assertSame( 'query', ShowAll::reason() );
	}

	public function test_query_logged_out_gives_null() {
		wp_set_current_user( 0 );
		$_GET['perfnotices_show_all'] = '1';
		$this->assertNull( ShowAll::reason() );
	}

	public function test_query_wins_over_broken_settings() {
		delete_option( Settings::OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$_GET['perfnotices_show_all'] = '1';
		$this->assertSame( 'query', ShowAll::reason() );
	}

	public function test_result_is_cached_for_the_request() {
		$this->assertNull( ShowAll::reason() );
		delete_option( Settings::OPTION );
		$this->assertNull( ShowAll::reason() );
	}

	/**
	 * With the editor unticked, each way of showing everything still prints everything and captures nothing, for both users.
	 */
	public function test_show_all_with_an_unticked_role_prints_everything_for_both_users() {
		require_once dirname( __DIR__ ) . '/fixtures/notice-lab.php';
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Firing core's hooks to exercise the fixtures.
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		perfnotices_lab_install( array( 'fixture-notice-info' ) );
		set_current_screen( 'dashboard' );
		foreach ( array( 'setting', 'query', 'broken' ) as $way ) {
			foreach ( array( 'administrator', 'editor' ) as $role ) {
				$settings = array_merge(
					Settings::defaults(),
					array(
						'capture_roles' => array( 'administrator' ),
						'show_all'      => 'setting' === $way,
					)
				);
				update_option( Settings::OPTION, $settings );
				$_GET = 'query' === $way ? array( 'perfnotices_show_all' => '1' ) : array();
				if ( 'broken' === $way ) {
					delete_option( Settings::OPTION );
				}
				ShowAll::reset();
				$id = self::factory()->user->create( array( 'role' => $role ) );
				wp_set_current_user( $id );
				remove_all_actions( 'admin_notices' );
				remove_all_actions( 'all_admin_notices' );
				perfnotices_lab_load( array( 'fixture-notice-info' ) );
				\Performant\AdminNoticesManager\Plugin::start_capture();
				ob_start();
				do_action( 'admin_notices' );
				do_action( 'all_admin_notices' );
				$out = ob_get_clean();
				$this->assertStringContainsString( 'Fixture info notice', $out, "$way $role" );
				$this->assertSame( 0, ( new \Performant\AdminNoticesManager\Store() )->count( $id ), "$way $role" );
			}
		}
		perfnotices_lab_remove();
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * With the editor ticked, show-all by the setting still prints everything for them and captures nothing.
	 * Unlike the unticked case above, capture is registered here, so HookWatcher's show-all check is what is exercised.
	 */
	public function test_show_all_with_a_ticked_editor_prints_everything_and_captures_nothing() {
		require_once dirname( __DIR__ ) . '/fixtures/notice-lab.php';
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Firing core's hooks to exercise the fixtures.
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		perfnotices_lab_install( array( 'fixture-notice-info' ) );
		set_current_screen( 'dashboard' );
		update_option(
			Settings::OPTION,
			array_merge(
				Settings::defaults(),
				array(
					'capture_roles' => array( 'administrator', 'editor' ),
					'show_all'      => true,
				)
			)
		);
		ShowAll::reset();
		$id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $id );
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		perfnotices_lab_load( array( 'fixture-notice-info' ) );
		\Performant\AdminNoticesManager\Plugin::start_capture();
		ob_start();
		do_action( 'admin_notices' );
		do_action( 'all_admin_notices' );
		$out = ob_get_clean();
		$this->assertStringContainsString( 'Fixture info notice', $out );
		$this->assertSame( 0, ( new \Performant\AdminNoticesManager\Store() )->count( $id ) );
		perfnotices_lab_remove();
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * The constant beats every other cause.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_constant_wins() {
		define( 'PERFORMANT_NOTICES_SHOW_ALL', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- The documented constant.
		delete_option( Settings::OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$_GET['perfnotices_show_all'] = '1';
		$this->assertSame( 'constant', ShowAll::reason() );
	}
}
