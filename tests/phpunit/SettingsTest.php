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

	public function test_migration_writes_defaults_with_autoload_on_once() {
		global $wpdb;
		update_option( Lifecycle::VERSION_OPTION, 1, false );
		( new Lifecycle() )->maybe_migrate();
		$this->assertSame( Settings::defaults(), get_option( Settings::OPTION ) );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Settings::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL -- Reading autoload in a test.
		$this->assertContains( $autoload, array( 'yes', 'on', 'auto' ) );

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
		// A junk payload with nothing valid stored gives the defaults, which keep error notices.
		$this->assertSame( Settings::defaults(), Settings::sanitize( 'junk' ) );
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

	public function test_form_values_with_only_keep_data_store_the_other_two_false() {
		$this->assertSame(
			array(
				'show_all'    => false,
				'keep_errors' => false,
				'keep_data'   => true,
			),
			Settings::sanitize( array( 'keep_data' => '1' ) )
		);
	}

	public function test_form_renders_defaults_when_option_is_corrupted() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( Settings::OPTION, 'garbage' );
		ob_start();
		Settings::render_form();
		$html = ob_get_clean();
		$this->assertMatchesRegularExpression( '/\[keep_errors\]" value="1"\s+checked/', $html );
		$this->assertDoesNotMatchRegularExpression( '/\[(show_all|keep_data)\]" value="1"\s+checked/', $html );
	}

	public function test_v02_defaults_with_no_stored_value() {
		delete_option( Settings::OPTION );
		$v = Settings::v02();
		$this->assertSame( array(), $v['source_rules'] );
		$this->assertSame( array_keys( wp_roles()->get_names() ), $v['capture_roles'] );
		$this->assertSame( 'index.php', $v['menu_parent'] );
		$this->assertTrue( $v['bubble_parent'] );
		$this->assertSame( 'source', $v['order'] );
	}

	public function test_v02_invalid_values_read_as_defaults_and_keep_v01_valid() {
		$rules = array(
			'plugin:good' => array(
				'rule'  => 'keep',
				'label' => '<b>Good</b>',
			),
			'bad key'     => array( 'rule' => 'keep' ),
			'core:x'      => array( 'rule' => 'keep' ),
			'unknown'     => array( 'rule' => 'keep' ),
			'theme:other' => array( 'rule' => 'collect' ),
		);
		// Store the invalid values raw: without this, update_option() may run sanitize() on write and the read check would prove nothing.
		remove_all_filters( 'sanitize_option_' . Settings::OPTION );
		update_option(
			Settings::OPTION,
			array(
				'show_all'      => false,
				'keep_errors'   => true,
				'keep_data'     => false,
				'source_rules'  => $rules,
				'capture_roles' => array( 'editor', 'nope' ),
				'menu_parent'   => 'edit.php',
				'bubble_parent' => 'yes',
				'order'         => 'oldest',
			)
		);
		$raw = get_option( Settings::OPTION );
		$this->assertSame( 'edit.php', $raw['menu_parent'], 'The stored value must still be invalid, or the read check tests nothing.' );
		$this->assertSame( 'oldest', $raw['order'], 'The stored value must still be invalid, or the read check tests nothing.' );
		$v = Settings::v02();
		$this->assertSame(
			array(
				'plugin:good' => array(
					'rule'  => 'keep',
					'label' => 'Good',
				),
			),
			$v['source_rules']
		);
		$this->assertSame( array( 'administrator', 'editor' ), $v['capture_roles'] );
		$this->assertSame( 'index.php', $v['menu_parent'] );
		$this->assertTrue( $v['bubble_parent'] );
		$this->assertSame( 'source', $v['order'] );
		$this->assertTrue( Settings::is_valid() );
		$this->assertNull( \Performant\AdminNoticesManager\ShowAll::reason() );
	}

	public function test_v02_valid_values_and_rule_cap() {
		$rules = array();
		for ( $i = 0; $i < 201; $i++ ) {
			$rules[ 'plugin:p' . $i ] = array(
				'rule'  => 'keep',
				'label' => str_repeat( 'x', 250 ),
			);
		}
		update_option(
			Settings::OPTION,
			array(
				'show_all'      => false,
				'keep_errors'   => true,
				'keep_data'     => false,
				'source_rules'  => $rules,
				'menu_parent'   => 'tools.php',
				'bubble_parent' => false,
				'order'         => 'newest',
			)
		);
		$v = Settings::v02();
		$this->assertCount( 200, $v['source_rules'] );
		$this->assertSame( 200, strlen( $v['source_rules']['plugin:p0']['label'] ) );
		$this->assertArrayNotHasKey( 'plugin:p200', $v['source_rules'] );
		$this->assertSame( 'tools.php', $v['menu_parent'] );
		$this->assertFalse( $v['bubble_parent'] );
		$this->assertSame( 'newest', $v['order'] );
	}

	public function test_administrator_is_always_a_capture_role() {
		update_option(
			Settings::OPTION,
			array(
				'show_all'      => false,
				'keep_errors'   => true,
				'capture_roles' => array(),
			)
		);
		$this->assertSame( array( 'administrator' ), Settings::v02()['capture_roles'] );
	}

	public function test_saving_the_v01_form_keeps_stored_v02_keys() {
		update_option(
			Settings::OPTION,
			array(
				'show_all'    => false,
				'keep_errors' => true,
				'keep_data'   => false,
				'order'       => 'newest',
				'menu_parent' => 'tools.php',
			)
		);
		$out = Settings::sanitize( array( 'show_all' => '1' ) );
		$this->assertSame( 'newest', $out['order'] );
		$this->assertSame( 'tools.php', $out['menu_parent'] );
		$this->assertTrue( $out['show_all'] );
		$this->assertArrayNotHasKey( 'capture_roles', $out );
		$this->assertSame( 'source', Settings::sanitize( array( 'order' => 'oldest' ) )['order'] );
	}

	public function test_the_option_group_keeps_core_s_manage_options_capability() {
		// core's options.php asks this filter; nothing of ours may loosen it.
		$this->assertFalse( has_filter( 'option_page_capability_perfnotices' ) );
		$this->assertSame( 'manage_options', apply_filters( 'option_page_capability_perfnotices', 'manage_options' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook for the option group, read only.
	}

	public function test_form_is_not_rendered_for_a_user_without_manage_options() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		ob_start();
		Settings::render_form();
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_an_invalid_payload_leaves_a_valid_stored_option_as_it_was() {
		Settings::register();
		$valid = array(
			'show_all'    => false,
			'keep_errors' => true,
			'keep_data'   => true,
		);
		update_option( Settings::OPTION, $valid );
		update_option( Settings::OPTION, 'junk' );
		$this->assertSame( $valid, get_option( Settings::OPTION ) );
	}
}
