<?php
/**
 * Badge: the count bubble on Dashboard → Notices and on its parent (SPEC §9 component 10, F2).
 *
 * @package Performant\AdminNoticesManager
 */

// The menu globals are how core builds the admin menu; the tests have to set them up directly.
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Badge;
use Performant\AdminNoticesManager\Panel;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\Store;
use WP_UnitTestCase;

/**
 * Covers the bubble on the menu, and keeping it right when the count changes during the request.
 */
class BadgeTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		update_option( Settings::OPTION, Settings::defaults() );
		$GLOBALS['menu']    = array(
			array( 'Dashboard', 'read', 'index.php', '', 'menu-top menu-icon-dashboard', 'menu-dashboard', 'dashicons-dashboard' ),
		);
		$GLOBALS['submenu'] = array();
	}

	public function tear_down() {
		$GLOBALS['menu']    = array();
		$GLOBALS['submenu'] = array();
		parent::tear_down();
	}

	private function user( $role = 'administrator' ) {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $id );
		return $id;
	}

	private function notice( $n ) {
		$hash = hash( 'sha256', "n$n" );
		return array(
			'id'         => substr( $hash, 0, 12 ),
			'hash'       => $hash,
			'source'     => array(
				'kind' => 'plugin',
				'slug' => 'acme',
			),
			'type'       => 'info',
			'markup'     => '<div class="notice notice-info"><p>n' . $n . '</p></div>',
			'url'        => 'index.php',
			'first_seen' => time(),
			'truncated'  => false,
		);
	}

	private function hold( $user_id, $count ) {
		global $wpdb;
		$list = array();
		for ( $n = 1; $n <= $count; $n++ ) {
			$notice                = $this->notice( $n );
			$list[ $notice['id'] ] = $notice;
		}
		update_user_meta(
			$user_id,
			$wpdb->get_blog_prefix() . Store::HELD,
			array(
				'notices' => $list,
				'dropped' => 0,
				'archive' => array(),
				'seen'    => array(),
			)
		);
	}

	private function build_menu() {
		( new Panel() )->add_page();
	}

	private function submenu_title( $menu_parent = 'index.php' ) {
		foreach ( $GLOBALS['submenu'][ $menu_parent ] ?? array() as $item ) {
			if ( Panel::SLUG === ( $item[2] ?? '' ) ) {
				return $item[0];
			}
		}
		return '';
	}

	private function dashboard_title( $menu_parent = 'index.php' ) {
		foreach ( $GLOBALS['menu'] as $item ) {
			if ( ( $item[2] ?? '' ) === $menu_parent ) {
				return $item[0];
			}
		}
		return '';
	}

	public function test_menu_bubble_shows_the_held_count_on_both_items() {
		$id = $this->user();
		$this->hold( $id, 3 );
		$this->build_menu();

		( new Badge() )->add_bubble();

		$this->assertStringContainsString( 'count-3', $this->submenu_title() );
		$this->assertStringContainsString( '3 held notices', $this->submenu_title() );
		$this->assertStringContainsString( 'count-3', $this->dashboard_title() );
		$this->assertStringContainsString( '3 held notices', $this->dashboard_title() );
	}

	private function place( $menu_parent, $bubble ) {
		update_option(
			Settings::OPTION,
			array_merge(
				Settings::defaults(),
				array(
					'menu_parent'   => $menu_parent,
					'bubble_parent' => $bubble,
				)
			)
		);
		$GLOBALS['menu'][] = array( 'Tools', 'read', 'tools.php', '', 'menu-top menu-icon-tools', 'menu-tools', 'dashicons-admin-tools' );
	}

	public function test_under_tools_the_bubble_is_on_our_item_and_the_tools_item() {
		$id = $this->user();
		$this->hold( $id, 3 );
		$this->place( 'tools.php', true );
		$this->build_menu();

		( new Badge() )->add_bubble();

		$this->assertStringContainsString( 'count-3', $this->submenu_title( 'tools.php' ) );
		$this->assertStringContainsString( 'count-3', $this->dashboard_title( 'tools.php' ) );
		$this->assertStringNotContainsString( 'awaiting-mod', $this->dashboard_title() );
	}

	public function test_with_the_parent_bubble_off_only_our_item_shows_the_count() {
		$id = $this->user();
		$this->hold( $id, 3 );
		$this->place( 'tools.php', false );
		$this->build_menu();

		( new Badge() )->add_bubble();

		$this->assertStringContainsString( 'count-3', $this->submenu_title( 'tools.php' ) );
		$this->assertStringContainsString( '>3<', $this->submenu_title( 'tools.php' ) );
		$this->assertStringNotContainsString( 'awaiting-mod', $this->dashboard_title( 'tools.php' ) );
		$this->assertStringNotContainsString( 'awaiting-mod', $this->dashboard_title() );
	}

	public function test_no_bubble_when_nothing_is_held() {
		$this->user();
		$this->build_menu();

		( new Badge() )->add_bubble();

		$this->assertStringNotContainsString( 'awaiting-mod', $this->submenu_title() );
		$this->assertStringNotContainsString( 'awaiting-mod', $this->dashboard_title() );
	}

	public function test_footer_is_empty_when_the_count_did_not_change() {
		$id = $this->user();
		$this->hold( $id, 3 );
		$this->build_menu();
		$badge = new Badge();
		$badge->add_bubble();

		ob_start();
		$badge->footer();
		$out = ob_get_clean();

		$this->assertSame( '', $out );
	}

	public function test_footer_updates_both_bubbles_when_a_notice_arrives_after_the_menu_was_built() {
		$id = $this->user();
		$this->hold( $id, 3 );
		$this->build_menu();
		$badge = new Badge();
		$badge->add_bubble();

		$this->hold( $id, 4 );
		ob_start();
		$badge->footer();
		$out = ob_get_clean();

		$this->assertSame( 1, substr_count( $out, '<script' ) );
		$this->assertStringContainsString( 'count-4', $out );
		$this->assertStringContainsString( '4 held notices', $out );
	}

	public function test_an_editor_sees_their_own_count_not_the_administrators() {
		$admin = $this->user( 'administrator' );
		$this->hold( $admin, 3 );
		$editor = $this->user( 'editor' );
		$this->hold( $editor, 1 );
		$this->build_menu();

		( new Badge() )->add_bubble();

		$this->assertStringContainsString( '1 held notice', $this->submenu_title() );
		$this->assertStringNotContainsString( '3 held', $this->submenu_title() );
	}

	public function test_building_the_menu_adds_no_queries_once_the_held_list_is_loaded() {
		global $wpdb;
		$id = $this->user();
		$this->hold( $id, 3 );
		$this->build_menu();
		( new Store() )->count( $id );

		$before = $wpdb->num_queries;
		( new Badge() )->add_bubble();

		$this->assertSame( $before, $wpdb->num_queries );
	}
}
