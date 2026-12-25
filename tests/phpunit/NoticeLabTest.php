<?php
/**
 * The notice lab: fixture plugins and theme that print the SPEC §8 notices.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use RuntimeException;
use WP_UnitTestCase;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Firing core's hooks to exercise the fixtures.

require_once dirname( __DIR__ ) . '/fixtures/notice-lab.php';

/**
 * Covers tests/fixtures/notice-lab.php and the fixtures.
 */
class NoticeLabTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		$all = array_merge( perfnotices_lab_plugin_slugs(), perfnotices_lab_theme_slugs() );
		perfnotices_lab_install( $all );
		perfnotices_lab_load( $all );
	}

	public function tear_down() {
		perfnotices_lab_remove();
		parent::tear_down();
	}

	private function notices( $hook ) {
		ob_start();
		try {
			do_action( $hook );
		} finally {
			$out = ob_get_clean();
		}
		return $out;
	}

	public function test_administrator_sees_every_admin_notice_and_the_throwing_one_throws() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		try {
			do_action( 'admin_notices' );
			$this->fail( 'Expected RuntimeException.' );
		} catch ( RuntimeException $e ) {
			$out = ob_get_clean();
		}
		foreach ( array( 'info', 'warning', 'error', 'administrators-only', 'closure', 'static method', 'object method', 'theme', 'saved', 'throwing' ) as $word ) {
			$this->assertStringContainsString( "Fixture $word notice", $out );
		}
	}

	public function test_editor_does_not_see_administrators_only_notice() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		ob_start();
		try {
			do_action( 'admin_notices' );
		} catch ( RuntimeException $e ) {
			unset( $e );
		}
		$out = ob_get_clean();
		$this->assertStringContainsString( 'Fixture info notice', $out );
		$this->assertStringNotContainsString( 'administrators-only', $out );
	}

	public function test_network_and_admin_init_notices_and_core_update() {
		// Core's own admin_init callbacks (version check) would call wordpress.org; keep only the fixture's.
		remove_all_actions( 'admin_init' );
		perfnotices_lab_load( array( 'fixture-notice-admin-init' ) );
		$this->assertStringContainsString( 'Fixture network notice', $this->notices( 'network_admin_notices' ) );
		$this->assertStringContainsString( 'Fixture admin_init echo', $this->notices( 'admin_init' ) );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin ); // On multisite only super admins get the update notice.
		}
		wp_set_current_user( $admin );
		require_once ABSPATH . 'wp-admin/includes/update.php';
		perfnotices_lab_offer_core_update();
		ob_start();
		update_nag();
		$this->assertNotSame( '', ob_get_clean() );
	}

	public function test_remove_leaves_nothing_behind() {
		perfnotices_lab_remove();
		foreach ( perfnotices_lab_plugin_slugs() as $slug ) {
			$this->assertDirectoryDoesNotExist( WP_PLUGIN_DIR . '/' . $slug );
		}
		$this->assertDirectoryDoesNotExist( get_theme_root() . '/fixture-notice-theme' );
		$this->assertFalse( get_site_transient( 'update_core' ) );
	}
}
