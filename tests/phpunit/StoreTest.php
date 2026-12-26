<?php
/**
 * Store: held and dismissed lists, the cap, write only on change, fail open.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\HookWatcher;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use Performant\AdminNoticesManager\SourceResolver;
use Performant\AdminNoticesManager\Store;
use RuntimeException;
use WP_UnitTestCase;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Firing core's hooks to exercise the fixtures.

require_once dirname( __DIR__ ) . '/fixtures/notice-lab.php';

/**
 * Covers Store with the notice lab and inline callbacks.
 */
class StoreTest extends WP_UnitTestCase {

	/**
	 * Notices (type => text) that inline callbacks print on every request.
	 *
	 * @var array<int, string>
	 */
	private $inline = array();

	/**
	 * Whether the lab fixtures are loaded on every request.
	 *
	 * @var bool
	 */
	private $lab = false;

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
		$_GET         = array();
		$this->inline = array();
		$this->lab    = false;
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
	}

	public function tear_down() {
		perfnotices_lab_remove();
		parent::tear_down();
	}

	private function use_lab() {
		$this->lab = true;
		$all       = array_merge( array( 'fixture-notice-info', 'fixture-notice-warning', 'fixture-notice-error', 'fixture-notice-admins-only' ), perfnotices_lab_theme_slugs() );
		perfnotices_lab_install( $all );
	}

	/**
	 * One admin request as the current user: callbacks added, plugin wired, the four hooks fired.
	 *
	 * @return string What the notice hooks printed.
	 */
	private function request() {
		foreach ( HookWatcher::HOOKS as $hook ) {
			remove_all_actions( $hook );
		}
		if ( $this->lab ) {
			perfnotices_lab_load( array( 'fixture-notice-info', 'fixture-notice-warning', 'fixture-notice-error', 'fixture-notice-admins-only' ) );
		}
		foreach ( $this->inline as $text ) {
			add_action(
				'admin_notices',
				static function () use ( $text ) {
					echo '<div class="notice notice-info"><p>' . $text . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test markup.
				}
			);
		}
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
		try {
			foreach ( HookWatcher::HOOKS as $hook ) {
				do_action( $hook );
			}
		} catch ( RuntimeException $e ) {
			unset( $e );
		} finally {
			$out = ob_get_clean();
			remove_filter( 'query', $log );
		}
		return $out;
	}

	private function admin() {
		$id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $id );
		return $id;
	}

	private function writes() {
		return array_filter(
			$this->queries,
			static function ( $sql ) {
				return (bool) preg_match( '/^\s*(UPDATE|INSERT|REPLACE|DELETE)/i', $sql );
			}
		);
	}

	public function test_lab_notices_are_held_with_their_fields_and_a_repeat_writes_nothing() {
		$user = $this->admin();
		$this->use_lab();
		$out = $this->request();
		$this->assertStringNotContainsString( 'Fixture info notice', $out );
		$this->assertStringContainsString( 'Fixture error notice', $out );
		$held = array_values( ( new Store() )->held( $user ) );
		$this->assertCount( 3, $held ); // Info, warning and the administrators-only one.
		$info = array_values( wp_list_filter( $held, array( 'type' => 'info' ) ) )[0];
		$this->assertSame( 'plugin', $info['source']['kind'] );
		$this->assertStringContainsString( 'Fixture info notice', $info['markup'] );
		$this->assertSame( substr( $info['hash'], 0, 12 ), $info['id'] );
		$this->assertArrayHasKey( 'url', $info );
		$this->assertIsInt( $info['first_seen'] );

		$this->request();
		$this->assertSame( array(), array_values( $this->writes() ) );
		$this->assertLessThanOrEqual( 1, count( $this->queries ) );
	}

	public function test_repeat_request_costs_one_read_and_seen_is_stored_without_a_transient() {
		global $wpdb;
		$user = $this->admin();
		$this->use_lab();
		$this->request();

		$seen = ( new Store() )->seen( $user );
		$this->assertNotEmpty( $seen );
		$this->assertSame( array( 'source', 'key', 'hook' ), array_keys( $seen[0] ) );

		wp_cache_delete( $user, 'user_meta' );
		wp_load_alloptions();
		$wpdb->queries = array();
		$this->request();
		$this->assertSame( array(), array_values( $this->writes() ) );
		$this->assertLessThanOrEqual( 1, count( $this->queries ) );
		$this->assertSame( $seen, ( new Store() )->seen( $user ) );
		$this->assertFalse( get_option( 'perfnotices_seen' ) );
		$this->assertFalse( get_transient( 'perfnotices_seen' ) );
	}

	public function test_a_different_hook_alone_writes_nothing_and_a_new_notice_writes_once_with_seen() {
		$user         = $this->admin();
		$this->inline = array( 'First' );
		$this->request();

		$store = new Store();
		$store->register();
		$notice = array_values( $store->held( $user ) )[0];
		$fresh  = new Store();
		$fresh->collect( $notice + array( 'hook' => 'user_admin_notices' ) );
		$this->queries = array();
		$log           = function ( $sql ) {
			$this->queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $log );
		$fresh->flush();
		remove_filter( 'query', $log );
		$this->assertSame( array(), array_values( $this->writes() ) );

		$this->inline = array( 'First', 'Second' );
		$this->request();
		$held_writes = array_filter(
			$this->writes(),
			static function ( $sql ) {
				return false !== strpos( $sql, 'perfnotices_held' );
			}
		);
		$this->assertCount( 1, $held_writes );
		$hooks = wp_list_pluck( ( new Store() )->seen( $user ), 'hook' );
		$this->assertContains( 'admin_notices', $hooks );
	}

	public function test_dismissed_reprint_is_not_held_or_printed_changed_one_is_and_restore_works() {
		$user         = $this->admin();
		$this->inline = array( 'First' );
		$this->request();
		$store = new Store();
		$id    = key( $store->held( $user ) );
		$this->assertTrue( $store->dismiss( $user, $id ) );
		$this->assertSame( 0, $store->count( $user ) );

		$out = $this->request();
		$this->assertStringNotContainsString( 'First', $out );
		$this->assertSame( 0, $store->count( $user ) );

		$this->inline = array( 'First, changed' );
		$this->request();
		$this->assertSame( 1, $store->count( $user ) );

		$hash = key( $store->dismissed( $user ) );
		$this->assertTrue( $store->restore( $user, $hash ) );
		$this->assertSame( 2, $store->count( $user ) );
		$this->assertFalse( $store->restore( $user, 'nope' ) );
		$this->assertFalse( $store->dismiss( $user, 'nope' ) );
	}

	public function test_archived_lists_dismissed_newest_first_and_skips_forgotten() {
		global $wpdb;
		$user         = $this->admin();
		$this->inline = array( 'One', 'Two', 'Three' );
		$this->request();
		$store = new Store();
		$ids   = array_keys( $store->held( $user ) );
		foreach ( $ids as $id ) {
			$store->dismiss( $user, $id );
		}
		$key       = $wpdb->get_blog_prefix() . Store::DISMISSED;
		$dismissed = get_user_meta( $user, $key, true );
		$hashes    = array_keys( $dismissed );
		$now       = time();
		$dismissed = array(
			$hashes[0] => $now - 300,
			$hashes[1] => $now - 100,
			$hashes[2] => $now - 200,
		);
		update_user_meta( $user, $key, $dismissed );

		$list = $store->archived( $user );
		$this->assertSame( array( $hashes[1], $hashes[2], $hashes[0] ), wp_list_pluck( $list, 'hash' ) );
		$this->assertSame( $now - 100, $list[0]['dismissed_at'] );
		$this->assertNotEmpty( $list[0]['markup'] );

		unset( $dismissed[ $hashes[1] ] );
		update_user_meta( $user, $key, $dismissed );
		$this->assertSame( array( $hashes[2], $hashes[0] ), wp_list_pluck( $store->archived( $user ), 'hash' ) );
	}

	public function test_cap_dismisses_the_oldest_and_counts_them() {
		$user = $this->admin();
		for ( $i = 0; $i < 60; $i++ ) {
			$this->inline[] = sprintf( 'Notice %02d', $i );
		}
		$this->request();
		$store = new Store();
		$this->assertSame( 50, $store->count( $user ) );
		$this->assertSame( 10, $store->dropped( $user ) );
		$this->assertCount( 10, $store->dismissed( $user ) );
	}

	public function test_dismissed_list_drops_old_entries_and_stays_within_200() {
		$user = $this->admin();
		$old  = array( 'old' => time() - 91 * DAY_IN_SECONDS );
		$many = array();
		for ( $i = 0; $i < 205; $i++ ) {
			$many[ 'h' . $i ] = time() - 1000 + $i;
		}
		update_user_option( $user, Store::DISMISSED, $old + $many );
		$this->inline = array( 'Trigger' );
		$this->request();
		$list = ( new Store() )->dismissed( $user );
		$this->assertArrayNotHasKey( 'old', $list );
		$this->assertCount( 200, $list );
		$this->assertArrayNotHasKey( 'h0', $list );
		$this->assertArrayHasKey( 'h204', $list );
	}

	public function test_each_user_has_their_own_list() {
		$this->use_lab();
		$admin = $this->admin();
		$this->request();
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$this->request();
		$store = new Store();
		$this->assertStringContainsString( 'administrators-only', wp_json_encode( $store->held( $admin ) ) );
		$this->assertStringNotContainsString( 'administrators-only', wp_json_encode( $store->held( $editor ) ) );
		$this->assertSame( 2, $store->count( $editor ) );
	}

	public function test_a_huge_notice_is_cut_on_a_character_boundary_and_marked() {
		$user         = $this->admin();
		$this->inline = array( str_repeat( 'é<b>', 300000 ) );
		$this->request();
		$held  = ( new Store() )->held( $user );
		$entry = reset( $held );
		$this->assertLessThanOrEqual( 10240, strlen( $entry['markup'] ) );
		$this->assertSame( 1, preg_match( '//u', $entry['markup'] ) );
		$this->assertTrue( $entry['truncated'] );
	}

	public function test_network_admin_uses_the_global_user_option() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$user = $this->admin();
		set_current_screen( 'dashboard-network' );
		$this->inline = array( 'Network' );
		$this->request();
		$this->assertNotEmpty( get_user_meta( $user, Store::HELD, true ) );
	}

	public function test_a_failed_write_prints_the_new_notices() {
		$this->admin();
		add_filter( 'update_user_metadata', '__return_false' );
		$this->inline = array( 'Must show' );
		$out          = $this->request();
		$this->assertStringContainsString( 'Must show', $out );
	}

	public function test_seen_entries_carry_a_key_and_old_ones_read_without_it() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		$store = new Store();
		$store->collect(
			array(
				'hash'   => str_repeat( 'a', 64 ),
				'hook'   => 'admin_notices',
				'source' => array(
					'kind' => 'plugin',
					'slug' => 'one',
				),
				'type'   => 'info',
				'markup' => '<div class="notice">x</div>',
			)
		);
		$store->flush();

		$this->assertSame( 'plugin:one', $store->seen( $user )[0]['key'] );

		global $wpdb;
		update_user_meta(
			$user,
			$wpdb->get_blog_prefix() . Store::HELD,
			array(
				'seen' => array(
					array(
						'source' => 'plugin:old',
						'hook'   => 'admin_notices',
					),
				),
			)
		);
		$this->assertArrayNotHasKey( 'key', ( new Store() )->seen( $user )[0] );
	}
}
