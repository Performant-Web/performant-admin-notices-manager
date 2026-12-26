<?php
/**
 * SourceRules: keep one source's notices where they are (SPEC F10).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\HookWatcher;
use Performant\AdminNoticesManager\KeepInPlaceRules;
use Performant\AdminNoticesManager\Plugin;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use Performant\AdminNoticesManager\SourceResolver;
use Performant\AdminNoticesManager\SourceRules;
use Performant\AdminNoticesManager\Store;
use RuntimeException;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/notice-lab.php';

/**
 * Covers SourceRules and its place in KeepInPlaceRules.
 */
class SourceRulesTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		ShowAll::reset();
		SourceResolver::reset_cache();
		SourceRules::reset();
		$_GET = array();
		perfnotices_lab_install( array( 'fixture-notice-info', 'fixture-notice-warning' ) );
		set_current_screen( 'dashboard' );
	}

	public function tear_down() {
		remove_all_filters( 'perfnotices_source_rules' );
		perfnotices_lab_remove();
		ShowAll::reset();
		SourceRules::reset();
		parent::tear_down();
	}

	private function rules( array $keys ) {
		$rules = array();
		foreach ( $keys as $key ) {
			$rules[ $key ] = array(
				'rule'  => 'keep',
				'label' => '',
			);
		}
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'source_rules' => $rules ) ) );
		SourceRules::reset();
	}

	private function request() {
		foreach ( HookWatcher::HOOKS as $hook ) {
			remove_all_actions( $hook );
		}
		remove_all_actions( 'all_admin_notices' );
		perfnotices_lab_load( array( 'fixture-notice-info', 'fixture-notice-warning' ) );
		Plugin::start_capture();
		ob_start();
		try {
			foreach ( HookWatcher::HOOKS as $hook ) {
				do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core's notice hooks.
			}
		} catch ( RuntimeException $e ) {
			unset( $e );
		} finally {
			$out = ob_get_clean();
		}
		return $out;
	}

	private function src( $kind, $slug ) {
		return array(
			'kind' => $kind,
			'slug' => $slug,
		);
	}

	private function admin() {
		$id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $id );
		return $id;
	}

	public function test_kept_source_prints_in_place_and_others_are_held() {
		$id = $this->admin();
		$this->rules( array( 'plugin:fixture-notice-info' ) );
		$out = $this->request();
		$this->assertStringContainsString( 'Fixture info notice', $out );
		$this->assertStringNotContainsString( 'Fixture warning notice', $out );
		$held = ( new Store() )->held( $id );
		$this->assertSame( 1, ( new Store() )->count( $id ) );
		$this->assertStringNotContainsString( 'Fixture info notice', wp_json_encode( $held ) );
	}

	public function test_core_and_unknown_never_match() {
		$this->rules( array( 'plugin:wp-admin', 'plugin:wp-includes' ) );
		$this->assertFalse( SourceRules::keeps( $this->src( 'core', '' ) ) );
		$this->assertFalse( SourceRules::keeps( $this->src( 'core', 'wp-admin' ) ) );
		$this->assertFalse( SourceRules::keeps( $this->src( 'unknown', '' ) ) );
	}

	public function test_show_all_beats_rules() {
		$id = $this->admin();
		$this->rules( array( 'plugin:fixture-notice-info' ) );
		update_option( Settings::OPTION, array_merge( get_option( Settings::OPTION ), array( 'show_all' => true ) ) );
		$out = $this->request();
		$this->assertStringContainsString( 'Fixture info notice', $out );
		$this->assertStringContainsString( 'Fixture warning notice', $out );
		$this->assertSame( 0, ( new Store() )->count( $id ) );
	}

	public function test_rule_for_removed_plugin_is_harmless() {
		$id = $this->admin();
		$this->rules( array( 'plugin:no-such-plugin', 'theme:no-such-theme' ) );
		$out = $this->request();
		$this->assertSame( 2, ( new Store() )->count( $id ) );
		$this->assertStringNotContainsString( 'Fixture', $out );
	}

	public function test_held_notice_stays_held_when_rule_becomes_keep() {
		$id = $this->admin();
		$this->rules( array() );
		$this->request();
		$store = new Store();
		$this->assertSame( 2, $store->count( $id ) );

		$this->rules( array( 'plugin:fixture-notice-info' ) );
		$out = $this->request();
		$this->assertStringContainsString( 'Fixture info notice', $out );
		$this->assertSame( 2, $store->count( $id ) );
		$held = $store->held( $id );
		$this->assertTrue( $store->dismiss( $id, (string) array_key_first( $held ) ) );
		$this->assertSame( 1, $store->count( $id ) );
	}

	public function test_same_name_different_slug_follow_own_rules() {
		$this->rules( array( 'plugin:a-plugin' ) );
		$this->assertTrue( SourceRules::keeps( $this->src( 'plugin', 'a-plugin' ) ) );
		$this->assertFalse( SourceRules::keeps( $this->src( 'plugin', 'b-plugin' ) ) );
		$this->assertFalse( SourceRules::keeps( $this->src( 'theme', 'a-plugin' ) ) );
	}

	public function test_filter_returning_non_array_is_ignored() {
		$this->rules( array( 'plugin:a-plugin' ) );
		add_filter( 'perfnotices_source_rules', '__return_false' );
		$this->assertTrue( SourceRules::keeps( $this->src( 'plugin', 'a-plugin' ) ) );
	}

	public function test_filter_result_is_validated() {
		add_filter(
			'perfnotices_source_rules',
			static function () {
				return array(
					'plugin:x' => array( 'rule' => 'keep' ),
					'plugin:y' => array( 'rule' => 'hold' ),
					'core:z'   => array( 'rule' => 'keep' ),
				);
			}
		);
		$this->assertTrue( SourceRules::keeps( $this->src( 'plugin', 'x' ) ) );
		$this->assertFalse( SourceRules::keeps( $this->src( 'plugin', 'y' ) ) );
	}

	/**
	 * SPEC §6.12: the query switch prints everything even with a keep rule stored.
	 */
	public function test_show_all_query_beats_rules() {
		$id = $this->admin();
		$this->rules( array( 'plugin:fixture-notice-info' ) );
		$_GET['perfnotices_show_all'] = '1';
		ShowAll::reset();
		$out = $this->request();
		$this->assertStringContainsString( 'Fixture info notice', $out );
		$this->assertStringContainsString( 'Fixture warning notice', $out );
		$this->assertSame( 0, ( new Store() )->count( $id ) );
		// The warning has no rule, so only the show-all check in keeps_callback() keeps it.
		$this->assertTrue( KeepInPlaceRules::keeps_callback( 'perfnotices_lab_print_warning', 'admin_notices' ) );
	}

	/**
	 * SPEC §6.12: the constant prints everything even with a keep rule stored.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_show_all_constant_beats_rules() {
		define( 'PERFORMANT_NOTICES_SHOW_ALL', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- The documented constant.
		$id = $this->admin();
		$this->rules( array( 'plugin:fixture-notice-info' ) );
		ShowAll::reset();
		$out = $this->request();
		$this->assertStringContainsString( 'Fixture info notice', $out );
		$this->assertStringContainsString( 'Fixture warning notice', $out );
		$this->assertSame( 0, ( new Store() )->count( $id ) );
		// The warning has no rule, so only the show-all check in keeps_callback() keeps it.
		$this->assertTrue( KeepInPlaceRules::keeps_callback( 'perfnotices_lab_print_warning', 'admin_notices' ) );
	}

	/**
	 * A plugin key named after a core folder does not change how core callbacks are kept.
	 */
	public function test_core_callbacks_kept_with_core_folder_rules() {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		$this->rules( array( 'plugin:wp-admin', 'plugin:wp-includes' ) );
		$this->assertTrue( KeepInPlaceRules::keeps_callback( 'update_nag', 'admin_notices' ) );
		$this->assertTrue( KeepInPlaceRules::keeps_callback( 'maintenance_nag', 'admin_notices' ) );
		$this->rules( array() );
		$this->assertTrue( KeepInPlaceRules::keeps_callback( 'update_nag', 'admin_notices' ) );
		$this->assertTrue( KeepInPlaceRules::keeps_callback( 'maintenance_nag', 'admin_notices' ) );
	}
}
