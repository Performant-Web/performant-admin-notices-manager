<?php
/**
 * Front-end cost: a request outside wp-admin hooks nothing of ours and runs no queries (SPEC §6.10, §10, §12).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Placement;
use Performant\AdminNoticesManager\Plugin;
use Performant\AdminNoticesManager\RoleRules;
use Performant\AdminNoticesManager\SettingsForm;
use Performant\AdminNoticesManager\SourceRules;
use ReflectionException;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionProperty;
use WP_UnitTestCase;

/**
 * Covers Plugin::boot() outside the admin.
 */
class FrontendCostTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$this->reset_boot();
	}

	public function test_front_end_request_hooks_nothing_of_ours() {
		$this->go_to( home_url( '/' ) );
		set_current_screen( 'front' );

		Plugin::boot();

		$this->assertSame( array(), $this->hooks_with_our_callbacks() );
	}

	public function test_front_end_boot_runs_no_queries() {
		global $wpdb;
		$this->go_to( home_url( '/' ) );
		set_current_screen( 'front' );

		$before = $wpdb->num_queries;
		Plugin::boot();

		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	public function test_ajax_request_captures_nothing_and_hooks_only_the_privacy_tools() {
		set_current_screen( 'dashboard' );
		add_filter( 'wp_doing_ajax', '__return_true' );

		Plugin::boot();

		// Core runs personal-data exporters and erasers through admin-ajax.php (SPEC §13); nothing else of ours, so no capture.
		$this->assertSame( array( 'wp_privacy_personal_data_exporters', 'wp_privacy_personal_data_erasers' ), $this->hooks_with_our_callbacks() );
	}

	public function test_rest_request_hooks_nothing_of_ours() {
		// REST_REQUEST can't be undefined once set in a test process, so this request is simulated by its URL.
		$this->go_to( rest_url( 'wp/v2/posts' ) );
		set_current_screen( 'front' );

		Plugin::boot();

		$this->assertSame( array(), $this->hooks_with_our_callbacks() );
	}

	/**
	 * The v0.2 settings classes are not loaded on a front-end request. Separate process: other tests in this run load them.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_front_end_request_loads_none_of_the_v02_settings_classes() {
		$this->go_to( home_url( '/' ) );
		set_current_screen( 'front' );

		Plugin::boot();

		foreach ( array( SourceRules::class, RoleRules::class, Placement::class, SettingsForm::class ) as $class ) {
			$this->assertFalse( class_exists( $class, false ), "$class is loaded on the front end" );
		}
	}

	public function test_boot_still_announces_itself_on_the_front_end() {
		$this->go_to( home_url( '/' ) );
		set_current_screen( 'front' );
		$announced = 0;
		add_action(
			'perfnotices_loaded',
			static function () use ( &$announced ) {
				++$announced;
			}
		);

		Plugin::boot();

		$this->assertSame( 1, $announced );
	}

	/**
	 * Forget that boot() ran, so a test can boot again in another context.
	 */
	private function reset_boot(): void {
		perfnotices_accessible( new ReflectionProperty( Plugin::class, 'booted' ) )->setValue( null, false );
		perfnotices_accessible( new ReflectionProperty( Plugin::class, 'lifecycle' ) )->setValue( null, null );
	}

	/**
	 * Hook names where a callback from src/ is attached, ignoring the boot callback and the activation hook (neither runs on a front-end request).
	 *
	 * @return string[]
	 */
	private function hooks_with_our_callbacks(): array {
		$found = array();
		foreach ( $GLOBALS['wp_filter'] as $hook => $wp_hook ) {
			if ( 'plugins_loaded' === $hook || 0 === strpos( $hook, 'activate_' ) ) {
				continue;
			}
			foreach ( $wp_hook->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( $this->is_our_callback( $callback['function'] ) ) {
						$found[] = $hook;
					}
				}
			}
		}
		return $found;
	}

	/**
	 * Whether a registered callback is defined under the plugin's src/ folder.
	 *
	 * @param callable $callback The callback as stored in $wp_filter.
	 */
	private function is_our_callback( $callback ): bool {
		try {
			$reflection = is_array( $callback ) || ( is_string( $callback ) && false !== strpos( $callback, '::' ) )
				? perfnotices_accessible( new ReflectionMethod( ...( is_array( $callback ) ? $callback : explode( '::', $callback, 2 ) ) ) )
				: new ReflectionFunction( $callback );
		} catch ( ReflectionException $e ) {
			// Core registers some callbacks on functions or classes that aren't loaded in this request: not ours.
			return false;
		}
		return 0 === strpos( (string) $reflection->getFileName(), PERFNOTICES_DIR . '/src/' );
	}
}
