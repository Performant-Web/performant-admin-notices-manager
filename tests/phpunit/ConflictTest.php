<?php
/**
 * SPEC §11: a second notice manager on the same hooks. Nothing errors and the count still adds up.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Diagnostics;
use Performant\AdminNoticesManager\HookWatcher;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use Performant\AdminNoticesManager\SourceResolver;
use Performant\AdminNoticesManager\Store;
use ReflectionClass;
use WP_UnitTestCase;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Firing core's hooks.

/**
 * A test-only stand-in for another notice manager, on both ends of admin_notices.
 */
class ConflictTest extends WP_UnitTestCase {

	/**
	 * What the stand-in swallowed at the end of the hook.
	 *
	 * @var string
	 */
	private $swallowed = '';

	public function set_up() {
		parent::set_up();
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		update_option( Settings::OPTION, Settings::defaults() );
		ShowAll::reset();
		SourceResolver::reset_cache();
		set_current_screen( 'dashboard' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter(
			'perfnotices_sources',
			static function ( $source, $callback ) {
				return $callback instanceof \Closure && 'plugin' === $source['kind'] && 'performant-admin-notices-manager' === $source['slug'] ? array(
					'kind' => 'plugin',
					'slug' => 'some-other-plugin',
				) : $source;
			},
			10,
			2
		);
	}

	public function test_a_second_manager_on_both_ends_changes_nothing_about_the_count() {
		$user  = get_current_user_id();
		$total = 7;
		$store = new Store();
		$this->run_request( $store, $total );

		$printed = substr_count( $this->swallowed, 'class="notice notice-' );
		$this->assertSame( $total, $store->count( $user ) + $printed + count( $store->dismissed( $user ) ) );
		$this->assertStringNotContainsString( 'decoy', $this->swallowed, 'The stand-in removed the decoy callback.' );
	}

	public function test_diagnostics_names_an_active_manager_from_the_list() {
		$folders = ( new ReflectionClass( Diagnostics::class ) )->getConstant( 'OTHER_MANAGERS' );
		$this->assertNotEmpty( $folders );
		update_option( 'active_plugins', array( $folders[0] . '/' . $folders[0] . '.php' ) );

		$this->assertStringContainsString( 'Other notice managers active: ' . $folders[0], ( new Diagnostics() )->text() );
	}

	/**
	 * Fire the four hooks with the stand-in manager around admin_notices.
	 *
	 * @param Store $store Store.
	 * @param int   $total Notices the producer prints.
	 */
	private function run_request( Store $store, int $total ): void {
		foreach ( HookWatcher::HOOKS as $hook ) {
			remove_all_actions( $hook );
		}
		add_action(
			'admin_notices',
			static function () use ( $total ) {
				for ( $i = 0; $i < $total; $i++ ) {
					echo '<div class="notice notice-info"><p>Produced ' . (int) $i . '</p></div>';
				}
			}
		);
		$decoy = static function () {
			echo '<div class="notice notice-info"><p>decoy</p></div>';
		};
		add_action( 'admin_notices', $decoy, 11 );

		add_action(
			'admin_notices',
			static function () use ( $decoy ) {
				remove_action( 'admin_notices', $decoy, 11 ); // Removes another plugin's callback.
				ob_start();
			},
			PHP_INT_MIN + 1
		);
		add_action(
			'admin_notices',
			function () {
				$this->swallowed = (string) ob_get_clean(); // Buffers and swallows.
			},
			PHP_INT_MAX
		);

		$store->register();
		( new HookWatcher( array( $store, 'collect' ) ) )->register();
		ob_start();
		foreach ( HookWatcher::HOOKS as $hook ) {
			do_action( $hook );
		}
		$this->swallowed .= (string) ob_get_clean();
	}
}
