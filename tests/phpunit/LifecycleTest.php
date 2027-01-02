<?php
/**
 * Lifecycle: schema version, migrations, registry.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Lifecycle;
use Performant\AdminNoticesManager\Plugin;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\Store;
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

	public function test_first_run_stores_version_with_autoload_on() {
		global $wpdb;
		( new Lifecycle() )->maybe_migrate();
		$this->assertSame( Lifecycle::SCHEMA_VERSION, (int) get_option( Lifecycle::VERSION_OPTION ) );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Lifecycle::VERSION_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL -- Reading autoload in a test.
		$this->assertContains( $autoload, array( 'yes', 'on', 'auto' ) );
	}

	public function test_second_run_makes_no_writes() {
		global $wpdb;
		$lifecycle = new Lifecycle();
		$lifecycle->maybe_migrate();
		$before = $wpdb->num_queries;
		$lifecycle->maybe_migrate();
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
	}

	public function test_upgrade_from_schema_1_keeps_data_and_settings() {
		global $wpdb;
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$v01  = array(
			'show_all'    => true,
			'keep_errors' => false,
			'keep_data'   => true,
		);
		$held = array(
			'notices' => array(
				'abc123abc123' => array(
					'id'         => 'abc123abc123',
					'hash'       => 'abc123abc123ff',
					'first_seen' => 100,
					'markup'     => '<div class="notice"><p>Hi</p></div>',
				),
			),
			'dropped' => 2,
			'archive' => array(),
			'seen'    => array(),
		);
		$gone = array( 'deadbeef' => 200 );
		$hkey = $wpdb->get_blog_prefix() . Store::HELD;
		$dkey = $wpdb->get_blog_prefix() . Store::DISMISSED;
		update_option( Lifecycle::VERSION_OPTION, 1, false );
		update_option( Settings::OPTION, $v01, false );
		update_user_meta( $user, $hkey, $held );
		update_user_meta( $user, $dkey, $gone );
		$held_before = wp_json_encode( get_user_meta( $user, $hkey, true ) );
		$gone_before = wp_json_encode( get_user_meta( $user, $dkey, true ) );

		$lifecycle = new Lifecycle();
		$lifecycle->maybe_migrate();

		$this->assertSame( Lifecycle::SCHEMA_VERSION, (int) get_option( Lifecycle::VERSION_OPTION ) );
		$this->assertSame( $held_before, wp_json_encode( get_user_meta( $user, $hkey, true ) ) );
		$this->assertSame( $gone_before, wp_json_encode( get_user_meta( $user, $dkey, true ) ) );
		$stored = get_option( Settings::OPTION );
		foreach ( $v01 as $key => $value ) {
			$this->assertSame( $value, $stored[ $key ] );
		}
		$read = Settings::get();
		$this->assertSame( $v01, array_intersect_key( $read, $v01 ) );
		$defaults = Settings::defaults();
		foreach ( array( 'source_rules', 'capture_roles', 'menu_parent', 'bubble_parent', 'order' ) as $key ) {
			$this->assertSame( $defaults[ $key ] ?? null, $read[ $key ] ?? null, $key );
		}

		$before = $wpdb->num_queries;
		$lifecycle->maybe_migrate();
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
		$this->assertSame( $stored, get_option( Settings::OPTION ) );
	}

	public function test_step_3_autoloads_existing_rows() {
		global $wpdb;
		$stored = array( 'keep_data' => true );
		update_option( Settings::OPTION, $stored, false );
		update_option( Lifecycle::VERSION_OPTION, 2, false );
		$autoload_of = static fn( string $name ) => $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL -- Reading autoload in a test.

		$this->assertNotContains( $autoload_of( Settings::OPTION ), array( 'yes', 'on', 'auto' ) );
		$this->assertNotContains( $autoload_of( Lifecycle::VERSION_OPTION ), array( 'yes', 'on', 'auto' ) );

		( new Lifecycle() )->maybe_migrate();

		$this->assertContains( $autoload_of( Settings::OPTION ), array( 'yes', 'on', 'auto' ) );
		$this->assertContains( $autoload_of( Lifecycle::VERSION_OPTION ), array( 'yes', 'on', 'auto' ) );
		$alloptions = wp_load_alloptions();
		$this->assertArrayHasKey( Settings::OPTION, $alloptions );
		$this->assertArrayHasKey( Lifecycle::VERSION_OPTION, $alloptions );
		$this->assertSame( $stored, get_option( Settings::OPTION ) );
		$this->assertSame( Lifecycle::SCHEMA_VERSION, (int) get_option( Lifecycle::VERSION_OPTION ) );

		$lifecycle = new Lifecycle();
		$before    = $wpdb->num_queries;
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
			),
			Lifecycle::registry()
		);
	}

	public function test_hooked_on_admin_init_only() {
		set_current_screen( 'dashboard' );
		perfnotices_accessible( new ReflectionProperty( Plugin::class, 'booted' ) )->setValue( null, false );
		perfnotices_accessible( new ReflectionProperty( Plugin::class, 'lifecycle' ) )->setValue( null, null );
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

	public function test_step_four_records_version_and_changes_no_stored_value() {
		$settings = array(
			'show_all'    => false,
			'keep_errors' => true,
			'keep_data'   => false,
			'order'       => 'newest',
		);
		update_option( \Performant\AdminNoticesManager\Settings::OPTION, $settings );
		update_option( Lifecycle::VERSION_OPTION, 3 );
		( new Lifecycle() )->maybe_migrate();
		$this->assertSame( 4, (int) get_option( Lifecycle::VERSION_OPTION ) );
		$this->assertSame( $settings, get_option( \Performant\AdminNoticesManager\Settings::OPTION ) );
		( new Lifecycle() )->maybe_migrate();
		$this->assertSame( 4, (int) get_option( Lifecycle::VERSION_OPTION ) );
		$this->assertSame( $settings, get_option( \Performant\AdminNoticesManager\Settings::OPTION ) );
	}
}
