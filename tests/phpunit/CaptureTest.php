<?php
/**
 * Capture on the four notice hooks, with the notice lab.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\HookWatcher;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use Performant\AdminNoticesManager\SourceResolver;
use RuntimeException;
use WP_UnitTestCase;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Firing core's hooks to exercise the fixtures.

require_once dirname( __DIR__ ) . '/fixtures/notice-lab.php';

/**
 * Covers HookWatcher and Capturer on the lab.
 */
class CaptureTest extends WP_UnitTestCase {

	/**
	 * Captured notices.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $collected = array();

	public function set_up() {
		parent::set_up();
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		update_option( Settings::OPTION, Settings::defaults() );
		ShowAll::reset();
		SourceResolver::reset_cache();
		$_GET            = array();
		$this->collected = array();
		$all             = array_merge( perfnotices_lab_plugin_slugs(), perfnotices_lab_theme_slugs() );
		perfnotices_lab_install( $all );
		perfnotices_lab_load( $all );
		remove_all_actions( 'admin_init' );
		perfnotices_lab_load( array( 'fixture-notice-admin-init' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$watcher = new HookWatcher(
			function ( array $notice ) {
				$this->collected[] = $notice;
			}
		);
		$watcher->register();
	}

	public function tear_down() {
		perfnotices_lab_remove();
		ShowAll::reset();
		parent::tear_down();
	}

	private function fire( $hook ) {
		ob_start();
		try {
			do_action( $hook );
		} catch ( RuntimeException $e ) {
			unset( $e ); // The throwing fixture; FailOpenTest covers it.
		} finally {
			$out = ob_get_clean();
		}
		return $out;
	}

	private function collected_texts() {
		return wp_list_pluck( $this->collected, 'text' );
	}

	public function test_other_plugins_notices_are_captured_and_attributed() {
		$out = $this->fire( 'admin_notices' );
		foreach ( array( 'info', 'warning', 'closure', 'static method', 'object method', 'theme', 'administrators-only' ) as $word ) {
			$this->assertStringNotContainsString( "Fixture $word notice", $out );
			$this->assertContains( "Fixture $word notice", $this->collected_texts(), $word );
		}
		$by_text = array_column( $this->collected, 'source', 'text' );
		$this->assertSame( 'fixture-notice-info', $by_text['Fixture info notice']['slug'] );
		$this->assertSame( 'plugin', $by_text['Fixture info notice']['kind'] );
		$this->assertSame( 'theme', $by_text['Fixture theme notice']['kind'] );
		$this->assertSame( 'fixture-notice-theme', $by_text['Fixture theme notice']['slug'] );
		$this->assertSame( 'admin_notices', $this->collected[0]['hook'] );
	}

	public function test_errors_stay_by_default() {
		$out = $this->fire( 'admin_notices' );
		$this->assertStringContainsString( 'Fixture error notice', $out );
		$this->assertNotContains( 'Fixture error notice', $this->collected_texts() );
	}

	public function test_core_update_nag_output_is_present_when_hooked() {
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		require_once ABSPATH . 'wp-admin/includes/update.php';
		perfnotices_lab_offer_core_update();
		remove_all_actions( 'admin_notices' );
		add_action( 'admin_notices', 'update_nag', 3 );
		( new HookWatcher( '__return_false' ) )->register();
		$out = $this->fire( 'admin_notices' );
		$this->assertStringContainsString( 'update-nag', $out );
	}

	public function test_network_hook_captures_and_admin_init_is_not_caught() {
		$this->fire( 'network_admin_notices' );
		$this->assertContains( 'Fixture network notice', $this->collected_texts() );

		$this->collected = array();
		$out             = $this->fire( 'admin_init' );
		$this->assertStringContainsString( 'Fixture admin_init echo', $out );
		$this->assertSame( array(), $this->collected );
	}

	public function test_show_all_prints_everything_and_collects_nothing() {
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'show_all' => true ) ) );
		ShowAll::reset();
		$out = $this->fire( 'admin_notices' );
		foreach ( array( 'info', 'warning', 'error', 'closure', 'static method', 'object method', 'theme', 'saved' ) as $word ) {
			$this->assertStringContainsString( "Fixture $word notice", $out );
		}
		$this->assertSame( array(), $this->collected );
	}
}
