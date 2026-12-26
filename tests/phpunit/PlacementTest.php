<?php
/**
 * Placement: the parent menu, the parent bubble and old links (SPEC §9 component 20, F12).
 *
 * @package Performant\AdminNoticesManager
 */

// The menu globals are how core builds the admin menu; the tests have to set them up directly.
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Panel;
use Performant\AdminNoticesManager\Placement;
use Performant\AdminNoticesManager\Settings;
use WP_UnitTestCase;

/**
 * Covers the three choices, the registration under each parent and the redirect.
 */
class PlacementTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$GLOBALS['submenu'] = array();
	}

	public function tear_down() {
		unset( $GLOBALS['pagenow'] );
		$_GET                      = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		set_current_screen( 'front' );
		$GLOBALS['submenu'] = array();
		parent::tear_down();
	}

	private function store( array $values ) {
		update_option( Settings::OPTION, array_merge( Settings::defaults(), $values ) );
	}

	private function registered_under( $menu_parent ) {
		foreach ( $GLOBALS['submenu'][ $menu_parent ] ?? array() as $item ) {
			if ( Panel::SLUG === $item[2] ) {
				return true;
			}
		}
		return false;
	}

	public function test_defaults_with_nothing_stored() {
		delete_option( Settings::OPTION );

		$this->assertSame( 'index.php', Placement::parent() );
		$this->assertTrue( Placement::bubble_on_parent() );
		$this->assertSame( 'source', Placement::order() );
	}

	public function test_tools_registers_the_page_under_tools_and_not_under_dashboard() {
		$this->store( array( 'menu_parent' => 'tools.php' ) );

		( new Panel() )->add_page();

		$this->assertTrue( $this->registered_under( 'tools.php' ) );
		$this->assertFalse( $this->registered_under( 'index.php' ) );
	}

	public function test_an_invalid_stored_parent_falls_back_to_the_dashboard() {
		$this->store( array( 'menu_parent' => 'users.php' ) );

		$this->assertSame( 'index.php', Placement::parent() );
	}

	public function test_network_admin_always_uses_the_dashboard() {
		$this->store( array( 'menu_parent' => 'tools.php' ) );
		set_current_screen( 'dashboard-network' );

		$this->assertSame( 'index.php', Placement::parent() );
	}

	/**
	 * Run the redirect and return the Location it sent, or null.
	 *
	 * @param string               $pagenow Current admin file.
	 * @param array<string,string> $get     Query arguments.
	 * @param string               $method  Request method.
	 */
	private function redirect( $pagenow, array $get, $method = 'GET' ) {
		$GLOBALS['pagenow']        = $pagenow;
		$_GET                      = $get;
		$_SERVER['REQUEST_METHOD'] = $method;
		$location                  = null;
		add_filter(
			'wp_redirect',
			static function ( $to ) use ( &$location ) {
				$location = $to;
				throw new \RuntimeException( 'redirected' );
			}
		);
		try {
			( new Placement() )->redirect_old_links();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		return $location;
	}

	public function test_an_old_link_is_redirected_and_keeps_its_arguments() {
		$this->store( array( 'menu_parent' => 'tools.php' ) );

		$to = $this->redirect(
			'index.php',
			array(
				'page'                 => 'perfnotices',
				'perfnotices_show_all' => '1',
			)
		);

		$this->assertStringContainsString( '/wp-admin/tools.php?', (string) $to );
		$this->assertStringContainsString( 'page=perfnotices', (string) $to );
		$this->assertStringContainsString( 'perfnotices_show_all=1', (string) $to );
	}

	public function test_nothing_else_is_redirected() {
		$this->store( array( 'menu_parent' => 'tools.php' ) );

		$this->assertNull( $this->redirect( 'tools.php', array( 'page' => 'perfnotices' ) ) );
		$this->assertNull( $this->redirect( 'index.php', array( 'page' => 'other' ) ) );
		$this->assertNull( $this->redirect( 'index.php', array( 'page' => 'perfnotices' ), 'POST' ) );
		$this->assertNull( $this->redirect( 'users.php', array( 'page' => 'perfnotices' ) ) );
	}
}
