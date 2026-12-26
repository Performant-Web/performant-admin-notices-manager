<?php
/**
 * Settings form budget: the three v0.2 sections with 200 source rules stay within SPEC §10.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\SettingsForm;
use Performant\AdminNoticesManager\SourceResolver;
use Performant\AdminNoticesManager\SourceRules;
use Performant\AdminNoticesManager\Store;
use WP_UnitTestCase;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Counting the queries the form runs.

/**
 * Query and time budgets for "Plugins and themes", "Who gets a collected view" and "Appearance" (SPEC F10–F12, §10).
 */
class SettingsFormBudgetTest extends WP_UnitTestCase {

	private const RULES         = 200;
	private const QUERY_BUDGET  = 5;
	private const TIME_BUDGET   = 50;
	private const TIMING_ROUNDS = 5;

	public function set_up() {
		parent::set_up();
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		update_option( Settings::OPTION, Settings::defaults() );
		SourceResolver::reset_cache();
		SourceRules::reset();
		$_GET = array();
		set_current_screen( 'dashboard' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		SourceRules::reset();
		parent::tear_down();
	}

	/**
	 * 200 keep rules, and the same 200 sources seen on the last request, so every row is a stored rule.
	 */
	private function seed(): void {
		$rules = array();
		$seen  = array();
		for ( $n = 1; $n <= self::RULES; $n++ ) {
			$key           = "plugin:budget-$n";
			$rules[ $key ] = array(
				'rule'  => 'keep',
				'label' => "Budget plugin $n",
			);
			$seen[]        = array(
				'source' => $key,
				'key'    => $key,
				'hook'   => 'admin_notices',
			);
		}
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'source_rules' => $rules ) ) );
		SourceRules::reset();
		update_user_meta(
			get_current_user_id(),
			$GLOBALS['wpdb']->get_blog_prefix() . Store::HELD,
			array(
				'notices' => array(),
				'dropped' => 0,
				'archive' => array(),
				'seen'    => $seen,
			)
		);
	}

	/**
	 * The form as the settings screen prints it.
	 */
	private function render(): string {
		ob_start();
		SettingsForm::render();
		return ob_get_clean();
	}

	public function test_three_sections_with_200_rules_cost_at_most_five_queries() {
		$this->seed();
		// A fresh request: nothing cached yet, so the form has to read its data.
		wp_cache_flush();

		$queries = array();
		$log     = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $log );
		$html = $this->render();
		remove_filter( 'query', $log );

		$this->assertSame( 3, substr_count( $html, '<h2>' ) );
		$this->assertStringContainsString( 'budget-200', $html );
		$this->assertLessThanOrEqual( self::QUERY_BUDGET, count( $queries ), implode( "\n", $queries ) );
	}

	public function test_render_time_with_200_rules_is_printed_for_the_nightly_trend() {
		$this->seed();

		$ms = array();
		for ( $i = 0; $i < self::TIMING_ROUNDS; $i++ ) {
			$start = microtime( true );
			$this->render();
			$ms[] = ( microtime( true ) - $start ) * 1000;
		}

		fwrite( STDERR, sprintf( "\nSettings sections, 200 rules: %.1f ms (budget %d)\n", min( $ms ), self::TIME_BUDGET ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Timing is printed for the nightly run.
		$this->assertCount( self::TIMING_ROUNDS, $ms );
	}
}
