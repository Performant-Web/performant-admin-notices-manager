<?php
/**
 * HookWatcher: order, additions, de-duplication input, and what a callback can see.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\HookWatcher;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use Performant\AdminNoticesManager\SourceResolver;
use WP_UnitTestCase;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's notice hooks.

/**
 * Covers HookWatcher.
 */
class HookWatcherTest extends WP_UnitTestCase {

	/**
	 * Captured notices.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $collected = array();

	/**
	 * Callbacks that ran, by name.
	 *
	 * @var string[]
	 */
	private $ran = array();

	public function set_up() {
		parent::set_up();
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		update_option( Settings::OPTION, Settings::defaults() );
		ShowAll::reset();
		SourceResolver::reset_cache();
		$this->collected = array();
		$this->ran       = array();
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		// Test closures live in this plugin's folder; attribute them to another plugin.
		add_filter(
			'perfnotices_sources',
			static function ( $source ) {
				return 'plugin' === $source['kind'] && 'performant-admin-notices-manager' === $source['slug'] ? array(
					'kind' => 'plugin',
					'slug' => 'some-other-plugin',
				) : $source;
			}
		);
	}

	private function watch() {
		( new HookWatcher(
			function ( array $notice ) {
				$this->collected[] = $notice;
			}
		) )->register();
	}

	private function recorder( $name, $html = '' ) {
		return function () use ( $name, $html ) {
			$this->ran[] = $name;
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test markup.
		};
	}

	public function test_order_is_kept_and_each_callback_runs_once() {
		$kept = $this->recorder( 'kept-15' );
		add_action( 'admin_notices', $this->recorder( 'a-5' ), 5 );
		add_action( 'admin_notices', $this->recorder( 'b-10' ), 10 );
		add_action( 'admin_notices', $this->recorder( 'c-10' ), 10 );
		add_action( 'admin_notices', $kept, 15 );
		add_action( 'admin_notices', $this->recorder( 'd-20' ), 20 );
		add_filter(
			'perfnotices_keep_in_place',
			static function ( $keep, $callback ) use ( $kept ) {
				return $callback === $kept ? true : $keep;
			},
			10,
			2
		);
		$this->watch();
		ob_start();
		do_action( 'admin_notices' );
		ob_end_clean();
		$this->assertSame( array( 'a-5', 'b-10', 'c-10', 'kept-15', 'd-20' ), $this->ran );
	}

	public function test_a_callback_added_while_running_runs_once_and_is_captured() {
		add_action(
			'admin_notices',
			function () {
				$this->ran[] = 'adder';
				add_action( 'admin_notices', $this->recorder( 'added', '<div class="notice notice-info"><p>Added</p></div>' ), 20 );
			},
			10
		);
		$this->watch();
		ob_start();
		do_action( 'admin_notices' );
		$out = ob_get_clean();
		$this->assertSame( array( 'adder', 'added' ), $this->ran );
		$this->assertStringNotContainsString( 'Added', $out );
		$this->assertSame( array( 'Added' ), wp_list_pluck( $this->collected, 'text' ) );
	}

	public function test_same_notice_on_two_hooks_arrives_twice_with_one_hash() {
		$html = '<div class="notice notice-info"><p>Twice</p></div>';
		add_action( 'admin_notices', $this->recorder( 'one', $html ) );
		add_action( 'all_admin_notices', $this->recorder( 'two', $html ) );
		$this->watch();
		ob_start();
		do_action( 'admin_notices' );
		do_action( 'all_admin_notices' );
		ob_end_clean();
		$this->assertCount( 2, $this->collected );
		$this->assertSame( $this->collected[0]['hash'], $this->collected[1]['hash'] );
	}

	/**
	 * SPEC §15 Q3: a plugin that looks itself up on the hook while it runs still finds itself.
	 */
	public function test_has_action_still_finds_the_callback_while_it_runs() {
		$found    = null;
		$callback = function () use ( &$found, &$callback ) {
			$found = has_action( 'admin_notices', $callback );
		};
		add_action( 'admin_notices', $callback, 10 );
		$this->watch();
		ob_start();
		do_action( 'admin_notices' );
		ob_end_clean();
		$this->assertSame( 10, $found );
	}
}
