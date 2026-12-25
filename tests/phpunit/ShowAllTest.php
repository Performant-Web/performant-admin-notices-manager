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
