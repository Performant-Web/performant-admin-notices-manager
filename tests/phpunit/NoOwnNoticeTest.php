<?php
/**
 * No notice of our own: nothing we print on any admin screen carries our marker (SPEC §6.1, §7).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Lifecycle;
use Performant\AdminNoticesManager\Plugin;
use Performant\AdminNoticesManager\Requirements;
use Performant\AdminNoticesManager\Settings;
use ReflectionProperty;
use WP_UnitTestCase;

/**
 * Covers the output of every admin notice hook on the main screens.
 */
class NoOwnNoticeTest extends WP_UnitTestCase {

	private const SCREENS = array( 'dashboard', 'edit-post', 'edit-page', 'plugins', 'options-general', 'upload', 'users' );
	private const HOOKS   = array( 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' );

	public function set_up() {
		parent::set_up();
		perfnotices_accessible( new ReflectionProperty( Plugin::class, 'booted' ) )->setValue( null, false );
		perfnotices_accessible( new ReflectionProperty( Plugin::class, 'lifecycle' ) )->setValue( null, null );
		delete_option( Lifecycle::VERSION_OPTION );
	}

	public function test_requirements_are_met_in_the_test_run() {
		$this->assertTrue( Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) );
	}

	public function test_no_notice_of_ours_after_activation_and_after_migration_from_an_older_version() {
		set_current_screen( 'dashboard' );
		( new Lifecycle() )->activate();
		update_option( Lifecycle::VERSION_OPTION, 0, false );
		( new Lifecycle() )->maybe_migrate();
		Plugin::boot();

		$this->assertNoNoticeOfOurs();
	}

	public function test_no_notice_of_ours_on_any_admin_screen() {
		set_current_screen( 'dashboard' );
		Plugin::boot();

		$this->assertNoNoticeOfOurs();
	}

	public function test_no_notice_of_ours_under_every_placement_and_order() {
		set_current_screen( 'dashboard' );
		Plugin::boot();
		foreach ( array( 'index.php', 'tools.php' ) as $menu_parent ) {
			foreach ( array( true, false ) as $bubble_parent ) {
				foreach ( array( 'source', 'newest' ) as $order ) {
					update_option(
						Settings::OPTION,
						array_merge(
							Settings::defaults(),
							array(
								'menu_parent'   => $menu_parent,
								'bubble_parent' => $bubble_parent,
								'order'         => $order,
							)
						)
					);
					$this->assertNoNoticeOfOurs();
				}
			}
		}
	}

	/**
	 * Fire each notice hook on each screen and check the markup for our marker and our text domain.
	 */
	private function assertNoNoticeOfOurs(): void {
		foreach ( self::SCREENS as $screen ) {
			set_current_screen( $screen );
			foreach ( self::HOOKS as $hook ) {
				ob_start();
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Core's notice hooks, fired by the test.
				do_action( $hook );
				$output = (string) ob_get_clean();

				$this->assertStringNotContainsString( 'data-perfnotices-notice', $output, "{$hook} on {$screen}" );
				$this->assertStringNotContainsString( 'performant-admin-notices-manager', $output, "{$hook} on {$screen}" );
			}
		}
	}
}
