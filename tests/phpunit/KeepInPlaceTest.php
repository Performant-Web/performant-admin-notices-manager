<?php
/**
 * KeepInPlaceRules: what stays where it is.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\KeepInPlaceRules;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use Performant\AdminNoticesManager\SourceResolver;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/notice-lab.php';

/**
 * Covers KeepInPlaceRules.
 */
class KeepInPlaceTest extends WP_UnitTestCase {

	/**
	 * The request method before the test.
	 *
	 * @var string|null
	 */
	private $method;

	public function set_up() {
		parent::set_up();
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		$this->method              = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : null;
		$_GET                      = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		update_option( Settings::OPTION, Settings::defaults() );
		ShowAll::reset();
		SourceResolver::reset_cache();
		perfnotices_lab_install( perfnotices_lab_plugin_slugs() );
		perfnotices_lab_load( perfnotices_lab_plugin_slugs() );
	}

	public function tear_down() {
		$_GET = array();
		if ( null === $this->method ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->method;
		}
		ShowAll::reset();
		SourceResolver::reset_cache();
		perfnotices_lab_remove();
		parent::tear_down();
	}

	private function notice( $type ) {
		return array( 'type' => $type );
	}

	public function test_core_callbacks_stay() {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		$this->assertTrue( KeepInPlaceRules::keeps_callback( 'update_nag', 'admin_notices' ) );
		$this->assertTrue( KeepInPlaceRules::keeps_callback( 'maintenance_nag', 'admin_notices' ) );
		$this->assertTrue( KeepInPlaceRules::keeps_callback( 'wp_kses_post', 'admin_notices' ) );
	}

	public function test_our_own_callbacks_stay() {
		$this->assertTrue( KeepInPlaceRules::keeps_callback( array( ShowAll::class, 'is_on' ), 'admin_notices' ) );
	}

	public function test_fixture_callback_is_captured_unless_filtered() {
		$this->assertFalse( KeepInPlaceRules::keeps_callback( 'perfnotices_lab_print_info', 'admin_notices' ) );

		$seen = array();
		add_filter(
			'perfnotices_keep_in_place',
			function ( $keep, $callback, $hook ) use ( &$seen ) {
				$seen = array( $callback, $hook );
				return true;
			},
			10,
			3
		);
		$this->assertTrue( KeepInPlaceRules::keeps_callback( 'perfnotices_lab_print_info', 'admin_notices' ) );
		$this->assertSame( array( 'perfnotices_lab_print_info', 'admin_notices' ), $seen );
	}

	public function test_show_all_keeps_every_lab_callback() {
		update_option(
			Settings::OPTION,
			array_merge( Settings::defaults(), array( 'show_all' => true ) )
		);
		ShowAll::reset();
		$this->assertTrue( ShowAll::is_on() );
		foreach ( array( 'perfnotices_lab_print_info', 'perfnotices_lab_print_warning', 'perfnotices_lab_print_error' ) as $callback ) {
			$this->assertTrue( KeepInPlaceRules::keeps_callback( $callback, 'admin_notices' ), $callback );
		}
	}

	public function test_errors_follow_the_setting() {
		$this->assertTrue( KeepInPlaceRules::keeps_notice( $this->notice( 'error' ) ) );
		update_option(
			Settings::OPTION,
			array_merge( Settings::defaults(), array( 'keep_errors' => false ) )
		);
		$this->assertFalse( KeepInPlaceRules::keeps_notice( $this->notice( 'error' ) ) );
	}

	public function test_success_kept_on_post() {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertTrue( KeepInPlaceRules::keeps_notice( $this->notice( 'success' ) ) );
	}

	public function test_success_not_kept_on_plain_get() {
		$this->assertFalse( KeepInPlaceRules::keeps_notice( $this->notice( 'success' ) ) );
	}

	/**
	 * Each result parameter keeps a success notice.
	 *
	 * @dataProvider result_params
	 * @param string $param Query parameter.
	 */
	public function test_success_kept_with_result_parameter( $param ) {
		$_GET[ $param ] = '1';
		$this->assertTrue( KeepInPlaceRules::keeps_notice( $this->notice( 'success' ) ) );
	}

	public function test_success_not_kept_with_unrelated_parameter() {
		$_GET['page'] = 'x';
		$this->assertFalse( KeepInPlaceRules::keeps_notice( $this->notice( 'success' ) ) );
	}

	/**
	 * Every parameter that a core screen reads for a result notice (WordPress 7.2, read in the dev image).
	 *
	 * @return array<string, array{string}>
	 */
	public function result_params() {
		$params = array();
		foreach ( array(
			'settings-updated', // template.php:1908.
			'updated',          // options-head.php:18, edit.php:349, user-edit.php:227.
			'message',          // edit-form-advanced.php:215, upload.php:125.
			'saved',            // SPEC §6.7 only: no wp-admin screen reads it.
			'deleted',          // plugins.php:716, edit.php:351, upload.php:58.
			'trashed',          // edit.php:352, upload.php:75.
			'untrashed',        // edit.php:353, upload.php:98.
			'activate',         // plugins.php:743.
			'deactivate',       // plugins.php:747.
			'update',           // users.php:654.
			'activated',        // themes.php:280.
			'activate-multi',   // plugins.php:745.
			'deactivate-multi', // plugins.php:749.
			'locked',           // edit.php:350.
			'attached',         // upload.php:24.
			'detach',           // upload.php:41.
		) as $param ) {
			$params[ $param ] = array( $param );
		}
		return $params;
	}

	public function test_result_parameters_are_exactly_the_core_list() {
		$expected = array_keys( $this->result_params() );
		$actual   = KeepInPlaceRules::RESULT_PARAMS;
		sort( $expected );
		sort( $actual );
		$this->assertSame( $expected, $actual );
	}

	public function test_result_parameters_include_spec_four() {
		foreach ( array( 'settings-updated', 'updated', 'message', 'saved' ) as $param ) {
			$this->assertContains( $param, KeepInPlaceRules::RESULT_PARAMS );
		}
	}

	public function test_info_and_warning_never_kept_by_these_rules() {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_GET['updated']           = '1';
		$this->assertFalse( KeepInPlaceRules::keeps_notice( $this->notice( 'info' ) ) );
		$this->assertFalse( KeepInPlaceRules::keeps_notice( $this->notice( 'warning' ) ) );
	}
}
