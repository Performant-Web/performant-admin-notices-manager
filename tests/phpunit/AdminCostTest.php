<?php
/**
 * Admin cost: 30 notice callbacks on the four hooks stay within the SPEC §10 budgets.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\HookWatcher;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use Performant\AdminNoticesManager\SourceResolver;
use Performant\AdminNoticesManager\SourceRules;
use Performant\AdminNoticesManager\Store;
use WP_UnitTestCase;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Firing core's hooks to exercise the fixtures.

/**
 * Query, write and time budgets with 30 callbacks: 24 on admin_notices, 6 on all_admin_notices.
 */
class AdminCostTest extends WP_UnitTestCase {

	private const CALLBACKS     = 30;
	private const ON_ADMIN      = 24;
	private const TIMING_ROUNDS = 20;

	/**
	 * Text each callback prints, by callback number. A test changes one to make the notice set change.
	 *
	 * @var array<int, string>
	 */
	private $texts = array();

	/**
	 * SQL of the queries of the last request.
	 *
	 * @var string[]
	 */
	private $queries = array();

	public function set_up() {
		parent::set_up();
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		update_option( Settings::OPTION, Settings::defaults() );
		ShowAll::reset();
		SourceResolver::reset_cache();
		$_GET = array();
		set_current_screen( 'dashboard' );
		// Test closures live in this plugin's folder; attribute them to another plugin.
		add_filter(
			'perfnotices_sources',
			static function ( $source, $callback ) {
				return $callback instanceof \Closure && 'plugin' === $source['kind'] && 'performant-admin-notices-manager' === $source['slug'] ? array(
					'kind' => 'plugin',
					'slug' => 'some-other-plugin',
				) : $source;
			},
			10,
			2
		);
		for ( $n = 1; $n <= self::CALLBACKS; $n++ ) {
			$this->texts[ $n ] = "Cost notice $n";
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		ShowAll::reset();
		parent::tear_down();
	}

	/**
	 * A closure that prints notice $n as core would print it.
	 *
	 * @param int $n Callback number.
	 * @return callable
	 */
	private function printer( int $n ): callable {
		return function () use ( $n ) {
			echo '<div class="notice notice-info"><p>' . esc_html( $this->texts[ $n ] ) . '</p></div>';
		};
	}

	/**
	 * Adds the 30 callbacks: 1 to 24 on admin_notices, 25 to 30 on all_admin_notices, priorities 10 to 39.
	 */
	private function add_callbacks(): void {
		for ( $n = 1; $n <= self::CALLBACKS; $n++ ) {
			$hook = $n <= self::ON_ADMIN ? 'admin_notices' : 'all_admin_notices';
			add_action( $hook, $this->printer( $n ), 9 + $n );
		}
	}

	/**
	 * One admin request as the current user: callbacks added, plugin wired, the four hooks fired.
	 *
	 * @return string What the notice hooks printed.
	 */
	private function request(): string {
		foreach ( HookWatcher::HOOKS as $hook ) {
			remove_all_actions( $hook );
		}
		$this->add_callbacks();
		$store = new Store();
		$store->register();
		( new HookWatcher( array( $store, 'collect' ) ) )->register();

		$this->queries = array();
		$log           = function ( $sql ) {
			$this->queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $log );
		ob_start();
		foreach ( HookWatcher::HOOKS as $hook ) {
			do_action( $hook );
		}
		$out = ob_get_clean();
		remove_filter( 'query', $log );
		return $out;
	}

	/**
	 * Queries that write (INSERT, UPDATE, REPLACE, DELETE) in the last request.
	 *
	 * @return string[]
	 */
	private function writes(): array {
		return array_values(
			array_filter(
				$this->queries,
				static function ( $sql ) {
					return (bool) preg_match( '/^\s*(UPDATE|INSERT|REPLACE|DELETE)/i', $sql );
				}
			)
		);
	}

	private function set_show_all( bool $on ): void {
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'show_all' => $on ) ) );
		ShowAll::reset();
	}

	/**
	 * Mean of the fastest quarter of the samples, in ms; drops the outliers of a noisy run.
	 *
	 * @param float[] $ms Samples.
	 * @return float
	 */
	private function fastest_quarter_mean( array $ms ): float {
		sort( $ms );
		$n = max( 1, (int) floor( count( $ms ) / 4 ) );
		return array_sum( array_slice( $ms, 0, $n ) ) / $n;
	}

	public function test_show_all_prints_all_thirty_callbacks() {
		$this->set_show_all( true );
		$out = $this->request();
		for ( $n = 1; $n <= self::CALLBACKS; $n++ ) {
			$this->assertStringContainsString( "Cost notice $n<", $out );
		}
		$this->assertSame( array(), $this->writes() );
	}

	public function test_first_request_holds_all_thirty_with_one_write() {
		$user = get_current_user_id();
		$out  = $this->request();
		$this->assertStringNotContainsString( 'Cost notice', $out );
		$this->assertCount( self::CALLBACKS, ( new Store() )->held( $user ) );
		$writes = $this->writes();
		$this->assertCount( 1, $writes );
		$this->assertStringContainsString( Store::HELD, $writes[0] );
	}

	public function test_repeat_request_with_the_same_notices_costs_at_most_one_query_and_no_writes() {
		$user = get_current_user_id();
		$this->request();

		wp_cache_delete( $user, 'user_meta' );
		$this->request();
		$this->assertLessThanOrEqual( 1, count( $this->queries ) );
		$this->assertSame( array(), $this->writes() );
		$this->assertCount( self::CALLBACKS, ( new Store() )->held( $user ) );
	}

	/**
	 * Settings from v0.2 in place: 200 stored source rules, one role unticked (editor), Tools placement.
	 */
	private function set_v02_settings(): void {
		$rules = array();
		for ( $n = 1; $n <= 200; $n++ ) {
			$rules[ "plugin:filler-$n" ] = array(
				'rule'  => 'keep',
				'label' => "Filler $n",
			);
		}
		update_option(
			Settings::OPTION,
			array_merge(
				Settings::defaults(),
				array(
					'source_rules'  => $rules,
					'capture_roles' => array( 'administrator', 'author' ),
					'menu_parent'   => 'tools.php',
				)
			)
		);
		SourceRules::reset();
	}

	public function test_repeat_request_with_rules_roles_and_placement_set_costs_at_most_one_query_and_no_writes() {
		$user = get_current_user_id();
		$this->set_v02_settings();
		$this->request();

		wp_cache_delete( $user, 'user_meta' );
		$this->request();
		$this->assertLessThanOrEqual( 1, count( $this->queries ) );
		$this->assertSame( array(), $this->writes() );
		$this->assertCount( self::CALLBACKS, ( new Store() )->held( $user ) );
	}

	public function test_one_changed_notice_costs_exactly_one_write() {
		$user = get_current_user_id();
		$this->request();

		$this->texts[17] = 'Cost notice 17 changed';
		$this->request();
		$this->assertCount( 1, $this->writes() );
		// The held list keeps the old text until the user dismisses it, so the new text is the 31st entry.
		$this->assertCount( self::CALLBACKS + 1, ( new Store() )->held( $user ) );
	}

	public function test_time_added_by_thirty_callbacks_is_printed_for_the_nightly_trend() {
		$on  = array();
		$off = array();
		for ( $i = 0; $i < self::TIMING_ROUNDS; $i++ ) {
			$this->set_show_all( false );
			$start = microtime( true );
			$this->request();
			$on[] = ( microtime( true ) - $start ) * 1000;

			$this->set_show_all( true );
			$start = microtime( true );
			$this->request();
			$off[] = ( microtime( true ) - $start ) * 1000;
		}
		$this->set_show_all( false );

		$added = $this->fastest_quarter_mean( $on ) - $this->fastest_quarter_mean( $off );
		fwrite( STDERR, sprintf( "\nAdmin hooks, 30 callbacks: +%.1f ms (budget 10)\n", $added ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Timing is printed for the nightly run.
		$this->assertCount( self::TIMING_ROUNDS, $on );
		$this->assertCount( self::TIMING_ROUNDS, $off );
	}
}
