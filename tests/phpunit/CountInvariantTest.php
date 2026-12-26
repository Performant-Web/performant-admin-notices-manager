<?php
/**
 * SPEC §12: the count never lies. Everything produced is held, printed or already dismissed.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\HookWatcher;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use Performant\AdminNoticesManager\SourceResolver;
use Performant\AdminNoticesManager\Store;
use WP_UnitTestCase;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Firing core's hooks.

/**
 * Covers the invariant over random notice sets.
 */
class CountInvariantTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		update_option( Settings::OPTION, Settings::defaults() );
		ShowAll::reset();
		SourceResolver::reset_cache();
		set_current_screen( 'dashboard' );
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
	}

	public function test_held_plus_printed_plus_dismissed_equals_produced() {
		mt_srand( 20260101 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- Fixed seed.
		$types = array( 'info', 'warning', 'success', 'error' );
		for ( $run = 0; $run < 20; $run++ ) {
			$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
			wp_set_current_user( $user );
			$texts = array();
			$total = mt_rand( 1, 30 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- Seeded.
			for ( $i = 0; $i < $total; $i++ ) {
				$texts[] = array( $types[ mt_rand( 0, 3 ) ], "Run $run notice $i" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- Seeded.
			}
			$store     = new Store();
			$dismissed = 0;
			// Dismiss a random few after a first request, then reprint everything.
			$out = $this->request( $texts );
			foreach ( array_slice( array_keys( $store->held( $user ) ), 0, mt_rand( 0, 3 ) ) as $id ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- Seeded.
				$store->dismiss( $user, $id );
				++$dismissed;
			}
			$out     = $this->request( $texts );
			$printed = substr_count( $out, 'class="notice notice-' );
			$this->assertSame( $store->count( $user ), count( $store->held( $user ) ) );
			$this->assertSame( $total, $store->count( $user ) + $printed + count( $store->dismissed( $user ) ), "run $run" );
		}
	}

	public function test_count_matches_the_held_list_under_every_placement_order_rule_and_role() {
		mt_srand( 20260202 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- Fixed seed.
		$roles = array( 'administrator', 'editor', 'author', 'subscriber' );
		for ( $run = 0; $run < 24; $run++ ) {
			$ticked = array_values( array_filter( $roles, static fn() => (bool) mt_rand( 0, 1 ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- Seeded.
			update_option(
				Settings::OPTION,
				array_merge(
					Settings::defaults(),
					array(
						'menu_parent'   => 0 === $run % 2 ? 'index.php' : 'tools.php',
						'bubble_parent' => 0 === intdiv( $run, 2 ) % 2,
						'order'         => 0 === intdiv( $run, 4 ) % 2 ? 'source' : 'newest',
						'source_rules'  => mt_rand( 0, 1 ) ? array( // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- Seeded.
							'plugin:some-other-plugin' => array(
								'rule'  => 'keep',
								'label' => '',
							),
						) : array(),
						'capture_roles' => $ticked,
					)
				)
			);
			$role = $roles[ $run % 4 ];
			$user = self::factory()->user->create( array( 'role' => $role ) );
			wp_set_current_user( $user );
			$texts = array();
			$total = mt_rand( 1, 20 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- Seeded.
			for ( $i = 0; $i < $total; $i++ ) {
				$texts[] = array( 'info', "Run $run notice $i" );
			}
			$store   = new Store();
			$out     = $this->request( $texts );
			$printed = substr_count( $out, 'class="notice notice-' );
			$this->assertSame( $store->count( $user ), count( $store->held( $user ) ), "run $run" );
			$this->assertSame( $total, $store->count( $user ) + $printed + count( $store->dismissed( $user ) ), "run $run" );
		}
	}

	/**
	 * One admin request that prints the given notices.
	 *
	 * @param array<int, array{0: string, 1: string}> $texts Type and text.
	 */
	private function request( array $texts ): string {
		foreach ( HookWatcher::HOOKS as $hook ) {
			remove_all_actions( $hook );
		}
		add_action(
			'admin_notices',
			static function () use ( $texts ) {
				foreach ( $texts as list( $type, $text ) ) {
					echo '<div class="notice notice-' . $type . '"><p>' . $text . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test markup.
				}
			}
		);
		$store = new Store();
		$store->register();
		( new HookWatcher( array( $store, 'collect' ) ) )->register();
		ob_start();
		foreach ( HookWatcher::HOOKS as $hook ) {
			do_action( $hook );
		}
		return (string) ob_get_clean();
	}
}
