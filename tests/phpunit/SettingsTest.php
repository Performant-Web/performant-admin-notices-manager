<?php
/**
 * Settings: option, defaults, sanitising, validity.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Lifecycle;
use Performant\AdminNoticesManager\Settings;
use WP_UnitTestCase;

/**
 * Covers Settings.
 */
class SettingsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Lifecycle::VERSION_OPTION );
		delete_option( Settings::OPTION );
	}

	public function test_migration_writes_defaults_with_autoload_off_once() {
		global $wpdb;
		update_option( Lifecycle::VERSION_OPTION, 1, false );
		( new Lifecycle() )->maybe_migrate();
		$this->assertSame( Settings::defaults(), get_option( Settings::OPTION ) );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Settings::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL -- Reading autoload in a test.
		$this->assertContains( $autoload, array( 'no', 'off' ) );

		$before = $wpdb->num_queries;
		( new Lifecycle() )->maybe_migrate();
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
	}

	public function test_migration_keeps_an_existing_value() {
		$value = array(
			'show_all'    => true,
			'keep_errors' => true,
			'keep_data'   => false,
		);
		update_option( Settings::OPTION, $value, false );
		update_option( Lifecycle::VERSION_OPTION, 1, false );
		( new Lifecycle() )->maybe_migrate();
		$this->assertSame( $value, get_option( Settings::OPTION ) );
	}

	public function test_sanitize_casts_and_drops_unknown_keys() {
		$this->assertSame(
			array(
				'show_all'    => true,
				'keep_errors' => false,
				'keep_data'   => false,
			),
			Settings::sanitize(
				array(
					'show_all'    => '1',
					'keep_errors' => '',
					'extra'       => 'x',
				)
			)
		);
		$this->assertSame(
			array(
				'show_all'    => false,
				'keep_errors' => false,
				'keep_data'   => false,
			),
			Settings::sanitize( 'junk' )
		);
	}

	public function test_is_valid() {
		$this->assertFalse( Settings::is_valid() );
		update_option( Settings::OPTION, 'text' );
		$this->assertFalse( Settings::is_valid() );
		update_option( Settings::OPTION, array( 'show_all' => false ) );
		$this->assertFalse( Settings::is_valid() );
		update_option(
			Settings::OPTION,
			array(
				'show_all'    => 'yes',
				'keep_errors' => true,
			)
		);
		$this->assertFalse( Settings::is_valid() );
		update_option( Settings::OPTION, Settings::defaults() );
		$this->assertTrue( Settings::is_valid() );
		update_option(
			Settings::OPTION,
			array(
				'show_all'    => false,
				'keep_errors' => true,
			)
		);
		$this->assertTrue( Settings::is_valid() );
	}

	public function test_get_returns_defaults_when_invalid_and_stored_when_valid() {
		$this->assertSame( Settings::defaults(), Settings::get() );
		update_option(
			Settings::OPTION,
			array(
				'show_all'    => true,
				'keep_errors' => false,
			)
		);
		$this->assertSame(
			array(
				'show_all'    => true,
				'keep_errors' => false,
				'keep_data'   => false,
			),
			Settings::get()
		);
	}
}
