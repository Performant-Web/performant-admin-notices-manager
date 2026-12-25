<?php
/**
 * Lifecycle: schema version, migrations, registry.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Lifecycle;
use Performant\AdminNoticesManager\Plugin;
use ReflectionProperty;
use RuntimeException;
use WP_UnitTestCase;

/**
 * Covers Lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Lifecycle::VERSION_OPTION );
	}

	public function test_first_run_stores_version_with_autoload_off() {
		global $wpdb;
		( new Lifecycle() )->maybe_migrate();
		$this->assertSame( Lifecycle::SCHEMA_VERSION, (int) get_option( Lifecycle::VERSION_OPTION ) );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Lifecycle::VERSION_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL -- Reading autoload in a test.
		$this->assertContains( $autoload, array( 'no', 'off' ) );
	}

	public function test_second_run_makes_no_writes() {
		global $wpdb;
		$lifecycle = new Lifecycle();
		$lifecycle->maybe_migrate();
		$before = $wpdb->num_queries;
		$lifecycle->maybe_migrate();
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
	}

	public function test_only_pending_steps_run_in_order_and_a_throw_stops_the_run() {
		update_option( Lifecycle::VERSION_OPTION, 1, false );
		$ran       = array();
		$lifecycle = new Lifecycle(
			array(
				3 => function () use ( &$ran ) {
					$ran[] = 3;
					throw new RuntimeException( 'boom' );
				},
				1 => function () use ( &$ran ) {
					$ran[] = 1;
				},
				2 => function () use ( &$ran ) {
					$ran[] = 2;
				},
			)
		);
		$lifecycle->maybe_migrate();
		$this->assertSame( array( 2, 3 ), $ran );
		$this->assertSame( 2, (int) get_option( Lifecycle::VERSION_OPTION ) );
	}

	public function test_activate_prints_nothing() {
		$this->expectOutputString( '' );
		( new Lifecycle() )->activate();
	}

	public function test_registry_lists_the_stored_names() {
		$this->assertSame(
			array(
				'options'      => array( 'perfnotices_settings', 'perfnotices_version' ),
				'user_options' => array( 'perfnotices_held', 'perfnotices_dismissed' ),
				'transients'   => array( 'perfnotices_seen' ),
			),
			Lifecycle::registry()
		);
	}

	public function test_hooked_on_admin_init_only() {
		set_current_screen( 'dashboard' );
		( new ReflectionProperty( Plugin::class, 'booted' ) )->setValue( null, false );
		( new ReflectionProperty( Plugin::class, 'lifecycle' ) )->setValue( null, null );
		Plugin::boot();

		$this->assertNotFalse( has_action( 'admin_init' ) );
		$found = false;
		foreach ( $GLOBALS['wp_filter']['admin_init']->callbacks as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				if ( is_array( $cb['function'] ) && $cb['function'][0] instanceof Lifecycle ) {
					$found = true;
				}
			}
		}
		$this->assertTrue( $found );
		foreach ( array( 'init', 'wp_loaded', 'wp' ) as $hook ) {
			if ( isset( $GLOBALS['wp_filter'][ $hook ] ) ) {
				foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks as $callbacks ) {
					foreach ( $callbacks as $cb ) {
						$this->assertFalse( is_array( $cb['function'] ) && $cb['function'][0] instanceof Lifecycle );
					}
				}
			}
		}
	}
}
