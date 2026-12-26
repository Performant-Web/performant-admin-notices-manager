<?php
/**
 * Multisite: each site admin and the network admin keep their own notices (SPEC §7, §9 Data, §11).
 *
 * @package Performant\AdminNoticesManager
 */

// The menu globals are how core builds the admin menu; the tests set them up directly.
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Badge;
use Performant\AdminNoticesManager\DismissHandler;
use Performant\AdminNoticesManager\HookWatcher;
use Performant\AdminNoticesManager\Panel;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use Performant\AdminNoticesManager\SourceResolver;
use Performant\AdminNoticesManager\Store;
use RuntimeException;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/notice-lab.php';

/**
 * Two sites and the network admin, one super admin who belongs to all of them.
 */
class MultisiteTest extends WP_UnitTestCase {

	/**
	 * Site ids.
	 *
	 * @var int
	 */
	private $site_a = 0;

	/**
	 * Site ids.
	 *
	 * @var int
	 */
	private $site_b = 0;

	/**
	 * The user.
	 *
	 * @var int
	 */
	private $user = 0;

	/**
	 * Where the last handler call redirected.
	 *
	 * @var string
	 */
	private $location = '';

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'multisite pass only' );
		}
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		update_option( Settings::OPTION, Settings::defaults() );
		ShowAll::reset();
		SourceResolver::reset_cache();
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();

		$this->site_a = self::factory()->blog->create();
		$this->site_b = self::factory()->blog->create();
		$this->user   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $this->user );
		add_user_to_blog( $this->site_a, $this->user, 'administrator' );
		add_user_to_blog( $this->site_b, $this->user, 'administrator' );
		wp_set_current_user( $this->user );
		// Each site keeps its own settings option; a site's first admin request creates it (Lifecycle).
		foreach ( array( $this->site_a, $this->site_b ) as $site ) {
			switch_to_blog( $site );
			update_option( Settings::OPTION, Settings::defaults() );
			restore_current_blog();
		}

		perfnotices_lab_install( array( 'fixture-notice-info', 'fixture-notice-network' ) );
		add_filter(
			'wp_redirect',
			function ( $location ) {
				$this->location = $location;
				throw new RuntimeException( 'redirect' );
			}
		);
	}

	public function tear_down() {
		perfnotices_lab_remove();
		$_POST              = array();
		$_REQUEST           = array();
		$GLOBALS['menu']    = array();
		$GLOBALS['submenu'] = array();
		parent::tear_down();
	}

	/**
	 * Meta key of a site's held list.
	 *
	 * @param int $site Site id.
	 */
	private function site_key( int $site ): string {
		global $wpdb;
		return $wpdb->get_blog_prefix( $site ) . Store::HELD;
	}

	/**
	 * The held list stored under a user meta key.
	 *
	 * @param string $key Meta key.
	 * @return array<string, mixed>
	 */
	private function stored( string $key ): array {
		wp_cache_delete( $this->user, 'user_meta' );
		$value = get_user_meta( $this->user, $key, true );
		return is_array( $value ) ? $value['notices'] : array();
	}

	/**
	 * Open an admin screen on the current site (or network admin) and fire the four hooks with the plugin wired.
	 *
	 * @param string $screen dashboard or dashboard-network.
	 */
	private function request( string $screen ): string {
		set_current_screen( $screen );
		foreach ( HookWatcher::HOOKS as $hook ) {
			remove_all_actions( $hook );
		}
		perfnotices_lab_load( array( 'fixture-notice-info', 'fixture-notice-network' ) );
		$store = new Store();
		$store->register();
		( new HookWatcher( array( $store, 'collect' ) ) )->register();
		// Core's admin header fires these on each kind of screen.
		$fired = 'dashboard-network' === $screen ? array( 'network_admin_notices', 'all_admin_notices' ) : array( 'admin_notices', 'all_admin_notices' );
		ob_start();
		try {
			foreach ( $fired as $hook ) {
				do_action( $hook );
			}
		} finally {
			$out = ob_get_clean();
		}
		return $out;
	}

	/**
	 * Hold a notice on a screen (site A, B or network) by visiting it.
	 *
	 * @param int|null $site Site id, or null for network admin.
	 */
	private function visit( ?int $site ): void {
		if ( null === $site ) {
			$this->request( 'dashboard-network' );
			return;
		}
		switch_to_blog( $site );
		$this->request( 'dashboard' );
		restore_current_blog();
	}

	private function post( string $method, string $action, array $fields ): void {
		$_POST    = $fields + array( '_wpnonce' => wp_create_nonce( $action ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Building the request.
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Building the request.
		try {
			( new DismissHandler() )->$method();
		} catch ( RuntimeException $e ) {
			unset( $e );
		}
	}

	public function test_site_a_capture_lands_in_site_a_only() {
		$this->visit( $this->site_a );

		$this->assertNotEmpty( $this->stored( $this->site_key( $this->site_a ) ) );
		$this->assertSame( array(), $this->stored( $this->site_key( $this->site_b ) ) );
		$this->assertSame( array(), $this->stored( Store::HELD ) );

		$this->visit( $this->site_b );
		$this->assertNotEmpty( $this->stored( $this->site_key( $this->site_b ) ) );
	}

	public function test_network_admin_notice_is_held_in_the_global_list_only() {
		$this->visit( null );

		$global = $this->stored( Store::HELD );
		$this->assertCount( 1, $global );
		$this->assertStringContainsString( 'Fixture network notice', array_values( $global )[0]['markup'] );
		$this->assertSame( array(), $this->stored( $this->site_key( $this->site_a ) ) );
		$this->assertSame( array(), $this->stored( $this->site_key( $this->site_b ) ) );
	}

	public function test_the_notices_screen_lists_the_list_of_where_it_is_opened() {
		$this->visit( $this->site_a );
		$this->visit( null );

		set_current_screen( 'dashboard-network' );
		ob_start();
		( new Panel() )->render();
		$network = ob_get_clean();
		$this->assertStringContainsString( 'Fixture network notice', $network );
		$this->assertStringNotContainsString( 'Fixture info notice', $network );

		switch_to_blog( $this->site_a );
		set_current_screen( 'dashboard' );
		ob_start();
		( new Panel() )->render();
		$site = ob_get_clean();
		restore_current_blog();
		$this->assertStringContainsString( 'Fixture info notice', $site );
		$this->assertStringNotContainsString( 'Fixture network notice', $site );
	}

	public function test_the_bubble_counts_the_list_of_where_it_is_shown() {
		$this->visit( $this->site_a );
		$this->visit( null );

		$bubble = function ( string $screen ): string {
			set_current_screen( $screen );
			$GLOBALS['menu']    = array( array( 'Dashboard', 'read', 'index.php', '', '', 'menu-dashboard', '' ) );
			$GLOBALS['submenu'] = array( 'index.php' => array( array( 'Notices', 'read', Panel::SLUG ) ) );
			( new Badge() )->add_bubble();
			return $GLOBALS['submenu']['index.php'][0][0];
		};

		$this->assertStringContainsString( 'count-1 ', $bubble( 'dashboard-network' ) );

		switch_to_blog( $this->site_b );
		$this->assertStringNotContainsString( 'perfnotices-bubble', $bubble( 'dashboard' ) );
		restore_current_blog();

		switch_to_blog( $this->site_a );
		$this->assertStringContainsString( 'count-1 ', $bubble( 'dashboard' ) );
		restore_current_blog();
	}

	public function test_dismiss_changes_only_the_list_its_scope_names() {
		$this->visit( $this->site_a );
		$this->visit( $this->site_b );
		$this->visit( null );
		$id_a = array_keys( $this->stored( $this->site_key( $this->site_a ) ) )[0];
		$id_g = array_keys( $this->stored( Store::HELD ) )[0];

		switch_to_blog( $this->site_a );
		$this->post(
			'dismiss',
			'perfnotices_dismiss',
			array(
				'id'    => $id_g,
				'scope' => 'global',
			)
		);
		restore_current_blog();
		$this->assertSame( array(), $this->stored( Store::HELD ) );
		$this->assertNotEmpty( $this->stored( $this->site_key( $this->site_a ) ) );
		$this->assertNotEmpty( $this->stored( $this->site_key( $this->site_b ) ) );

		switch_to_blog( $this->site_a );
		$this->post(
			'dismiss',
			'perfnotices_dismiss',
			array(
				'id'    => $id_a,
				'scope' => 'site',
			)
		);
		restore_current_blog();
		$this->assertSame( array(), $this->stored( $this->site_key( $this->site_a ) ) );
		$this->assertNotEmpty( $this->stored( $this->site_key( $this->site_b ) ) );
	}

	public function test_cores_network_update_notice_still_prints_in_network_admin() {
		perfnotices_lab_offer_core_update();
		add_action( 'network_admin_notices', 'update_nag', 3 );
		set_current_screen( 'dashboard-network' );
		$store = new Store();
		$store->register();
		( new HookWatcher( array( $store, 'collect' ) ) )->register();
		ob_start();
		do_action( 'network_admin_notices' );
		$out = ob_get_clean();

		$this->assertStringContainsString( 'update-nag', $out );
		$this->assertStringContainsString( '99.0', $out );
		$this->assertSame( array(), $this->stored( Store::HELD ) );
	}

	public function test_v02_rules_are_per_site_and_network_admin_gets_defaults() {
		$rules = array(
			'plugin:x' => array(
				'rule'  => 'keep',
				'label' => 'X',
			),
		);
		switch_to_blog( $this->site_a );
		update_option(
			Settings::OPTION,
			array(
				'show_all'     => false,
				'keep_errors'  => true,
				'keep_data'    => false,
				'source_rules' => $rules,
			)
		);
		$this->assertSame( $rules, Settings::v02()['source_rules'] );
		restore_current_blog();

		switch_to_blog( $this->site_b );
		$this->assertSame( array(), Settings::v02()['source_rules'] );
		restore_current_blog();

		switch_to_blog( $this->site_a );
		set_current_screen( 'dashboard-network' );
		$this->assertTrue( is_network_admin(), 'The network screen must make is_network_admin() true, or the defaults check below proves nothing.' );
		$this->assertSame( array(), Settings::v02()['source_rules'] );
		set_current_screen( 'dashboard' );
		$this->assertFalse( is_network_admin() );
		$this->assertSame( $rules, Settings::v02()['source_rules'], 'The stored rule must read back once the screen is no longer network admin.' );
		restore_current_blog();
		set_current_screen( 'dashboard' );
	}
}
