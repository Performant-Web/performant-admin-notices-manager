<?php
/**
 * Diagnostics: the Copy diagnostics block.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Diagnostics;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use WP_UnitTestCase;

/**
 * Covers the text, the Site Health section, the screen section and the script.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		update_option( Settings::OPTION, Settings::defaults() );
		ShowAll::reset();
		$_GET = array();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		ShowAll::reset();
		wp_dequeue_script( 'clipboard' );
		parent::tear_down();
	}

	public function test_text_has_versions_settings_and_sorted_plugins() {
		update_option( 'active_plugins', array( 'zeta/zeta.php', 'alpha/alpha.php' ) );
		$text = ( new Diagnostics() )->text();

		$this->assertStringContainsString( PERFNOTICES_VERSION, $text );
		$this->assertStringContainsString( 'WordPress: ' . get_bloginfo( 'version' ), $text );
		$this->assertStringContainsString( 'PHP: ' . PHP_VERSION, $text );
		$this->assertStringContainsString( 'show_all=no, keep_errors=yes, keep_data=no', $text );
		$this->assertLessThan( strpos( $text, 'zeta' ), strpos( $text, 'alpha' ) );
		$this->assertStringNotContainsString( '@', $text );
		$this->assertStringNotContainsString( '<', $text );
		$parts = wp_parse_url( home_url() );
		$this->assertStringContainsString( 'Site: ' . $parts['scheme'] . '://' . $parts['host'] . "\n", $text );
	}

	public function test_v02_defaults_are_listed() {
		$roles = array_keys( wp_roles()->get_names() );
		sort( $roles );
		$text = ( new Diagnostics() )->text();

		$this->assertStringContainsString( 'Source rules: none' . "\n", $text );
		$this->assertStringContainsString( 'Roles collected: ' . implode( ', ', $roles ) . "\n", $text );
		$this->assertStringContainsString( 'Placement: menu_parent=index.php, bubble_parent=yes, order=source', $text );
	}

	public function test_v02_choices_are_listed() {
		update_option(
			Settings::OPTION,
			array_merge(
				Settings::defaults(),
				array(
					'source_rules'  => array(
						'theme:a'  => array(
							'rule'  => 'keep',
							'label' => 'A',
						),
						'plugin:b' => array(
							'rule'  => 'keep',
							'label' => 'B',
						),
					),
					'capture_roles' => array( 'author' ),
					'menu_parent'   => 'tools.php',
					'bubble_parent' => false,
					'order'         => 'newest',
				)
			)
		);
		$text = ( new Diagnostics() )->text();

		$this->assertStringContainsString( 'Source rules: 2 kept in place: plugin:b, theme:a' . "\n", $text );
		$this->assertStringContainsString( 'Roles collected: administrator, author' . "\n", $text );
		$this->assertStringContainsString( 'Placement: menu_parent=tools.php, bubble_parent=no, order=newest', $text );
		$this->assertStringNotContainsString( '@', $text );
	}

	public function test_other_manager_is_named_and_warned_about() {
		update_option( 'active_plugins', array( 'admin-notices-manager/admin-notices-manager.php' ) );
		$diagnostics = new Diagnostics();

		$this->assertStringContainsString( 'Other notice managers active: admin-notices-manager', $diagnostics->text() );
		$this->assertStringContainsString( 'also manages admin notices', $diagnostics->section() );
	}

	public function test_no_other_manager_says_none() {
		update_option( 'active_plugins', array() );
		$diagnostics = new Diagnostics();

		$this->assertStringContainsString( 'Other notice managers active: none', $diagnostics->text() );
		$this->assertStringNotContainsString( 'also manages admin notices', $diagnostics->section() );
	}

	public function test_seen_entries_are_listed() {
		global $wpdb;
		$id = get_current_user_id();
		update_user_meta(
			$id,
			$wpdb->get_blog_prefix() . 'perfnotices_held',
			array(
				'notices' => array(),
				'dropped' => 0,
				'archive' => array(),
				'seen'    => array(
					array(
						'source' => 'plugin:one',
						'hook'   => 'admin_notices',
					),
					array(
						'source' => 'theme:two',
						'hook'   => 'all_admin_notices',
					),
				),
			)
		);
		$text = ( new Diagnostics() )->text();

		$this->assertStringContainsString( 'plugin:one on admin_notices', $text );
		$this->assertStringContainsString( 'theme:two on all_admin_notices', $text );
	}

	public function test_site_health_section() {
		$info = ( new Diagnostics() )->site_health( array() );

		$this->assertArrayHasKey( 'performant-admin-notices-manager', $info );
		$this->assertNotEmpty( $info['performant-admin-notices-manager']['fields'] );
	}

	public function test_section_absent_for_editor() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( '', ( new Diagnostics() )->section() );
	}

	public function test_clipboard_only_on_our_screen() {
		$diagnostics = new Diagnostics();
		$diagnostics->enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'clipboard', 'enqueued' ) );

		$diagnostics->enqueue( 'dashboard_page_perfnotices' );
		$this->assertTrue( wp_script_is( 'clipboard', 'enqueued' ) );
	}
}
