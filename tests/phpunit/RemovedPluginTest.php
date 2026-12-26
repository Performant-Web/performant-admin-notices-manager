<?php
/**
 * A held notice from a plugin that is gone stays (SPEC §6.4, §12).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\HookWatcher;
use Performant\AdminNoticesManager\Panel;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use Performant\AdminNoticesManager\SourceResolver;
use Performant\AdminNoticesManager\Store;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/notice-lab.php';

/**
 * Covers a plugin deactivated and removed between two loads.
 */
class RemovedPluginTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		update_option( Settings::OPTION, Settings::defaults() );
		ShowAll::reset();
		SourceResolver::reset_cache();
		$_GET = array();
		set_current_screen( 'dashboard' );
	}

	public function tear_down() {
		perfnotices_lab_remove();
		parent::tear_down();
	}

	public function test_a_held_notice_of_a_removed_plugin_stays_counted_and_is_labelled() {
		global $wpdb;
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		$markup = '<div class="notice notice-info"><p>Left by a gone plugin</p></div>';
		$hash   = hash( 'sha256', $markup );
		$id     = substr( $hash, 0, 12 );
		update_user_meta(
			$user,
			$wpdb->get_blog_prefix() . Store::HELD,
			array(
				'notices' => array(
					$id => array(
						'id'         => $id,
						'hash'       => $hash,
						'source'     => array(
							'kind' => 'plugin',
							'slug' => 'gone-plugin',
						),
						'type'       => 'info',
						'markup'     => $markup,
						'url'        => 'index.php',
						'first_seen' => 100,
						'truncated'  => false,
					),
				),
				'dropped' => 0,
				'archive' => array(),
				'seen'    => array(),
			)
		);

		// One capture request with the lab's callbacks.
		$slugs = array( 'fixture-notice-info', 'fixture-notice-warning' );
		perfnotices_lab_install( $slugs );
		foreach ( HookWatcher::HOOKS as $hook ) {
			remove_all_actions( $hook );
		}
		perfnotices_lab_load( $slugs );
		$store = new Store();
		$store->register();
		( new HookWatcher( array( $store, 'collect' ) ) )->register();
		ob_start();
		foreach ( HookWatcher::HOOKS as $hook ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook.
			do_action( $hook );
		}
		ob_end_clean();
		$store->flush();

		$fresh = new Store();
		$this->assertArrayHasKey( $id, $fresh->held( $user ) );
		$this->assertSame( 3, $fresh->count( $user ) ); // The old one, plus the lab's info and warning.

		ob_start();
		( new Panel() )->render();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Removed plugin (gone-plugin)', $html );
		$this->assertStringContainsString( 'Left by a gone plugin', $html );
	}
}
