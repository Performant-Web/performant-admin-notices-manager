<?php
/**
 * SourceResolver: which plugin, theme or core file a callback lives in.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Closure;
use Performant\AdminNoticesManager\SourceResolver;
use WP_UnitTestCase;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Fixture class names.

require_once dirname( __DIR__ ) . '/fixtures/notice-lab.php';

/**
 * Covers SourceResolver.
 */
class SourceResolverTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		deactivate_plugins( 'performant-admin-notices-manager/performant-admin-notices-manager.php' );
		$all = array_merge( perfnotices_lab_plugin_slugs(), perfnotices_lab_theme_slugs() );
		perfnotices_lab_install( $all );
		perfnotices_lab_load( $all );
		SourceResolver::reset_cache();
	}

	public function tear_down() {
		SourceResolver::reset_cache();
		perfnotices_lab_remove();
		parent::tear_down();
	}

	private function plugin( $slug ) {
		return array(
			'kind' => 'plugin',
			'slug' => $slug,
		);
	}

	/** The closure the callables fixture hooked on admin_notices. */
	private function fixture_closure() {
		global $wp_filter;
		foreach ( $wp_filter['admin_notices']->callbacks as $callbacks ) {
			foreach ( $callbacks as $item ) {
				if ( $item['function'] instanceof Closure && str_contains( ( new \ReflectionFunction( $item['function'] ) )->getFileName(), 'fixture-notice-callables' ) ) {
					return $item['function'];
				}
			}
		}
		$this->fail( 'Fixture closure not hooked.' );
	}

	public function test_fixture_callables_resolve_to_their_plugin() {
		$expected = $this->plugin( 'fixture-notice-callables' );
		$this->assertSame( $expected, SourceResolver::resolve( $this->fixture_closure() ) );
		$this->assertSame( $expected, SourceResolver::resolve( array( 'Perfnotices_Lab_Callables', 'print_static' ) ) );
		$this->assertSame( $expected, SourceResolver::resolve( array( new \Perfnotices_Lab_Callables(), 'print_object' ) ) );
		$this->assertSame( $expected, SourceResolver::resolve( 'Perfnotices_Lab_Callables::print_static' ) );
		$this->assertSame( $expected, SourceResolver::resolve( 'perfnotices_lab_print_saved' ) );
	}

	public function test_invokable_object_resolves_to_its_file() {
		$invokable = new class() {
			/** Invoke. */
			public function __invoke() {}
		};
		$this->assertSame( $this->plugin( 'performant-admin-notices-manager' ), SourceResolver::resolve( $invokable ) );
	}

	public function test_theme_function_resolves_to_theme() {
		$this->assertSame(
			array(
				'kind' => 'theme',
				'slug' => 'fixture-notice-theme',
			),
			SourceResolver::resolve( 'perfnotices_lab_print_theme' )
		);
	}

	public function test_core_functions_resolve_to_core() {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		$core = array(
			'kind' => 'core',
			'slug' => '',
		);
		$this->assertSame( $core, SourceResolver::resolve( 'update_nag' ) );
		$this->assertSame( $core, SourceResolver::resolve( 'maintenance_nag' ) );
		$this->assertSame( $core, SourceResolver::resolve( 'wp_normalize_path' ) );
	}

	public function test_internal_and_unreadable_callbacks_are_unknown() {
		$unknown = array(
			'kind' => 'unknown',
			'slug' => '',
		);
		$this->assertSame( $unknown, SourceResolver::resolve( 'strlen' ) );
		$this->assertSame( $unknown, SourceResolver::resolve( 'no_such_function_here' ) );
		$this->assertSame( $unknown, SourceResolver::resolve( 42 ) );
	}

	public function test_closure_in_this_test_belongs_to_our_plugin() {
		$this->assertSame( $this->plugin( 'performant-admin-notices-manager' ), SourceResolver::resolve( static function () {} ) );
	}

	public function test_filter_can_change_the_result_and_invalid_results_are_ignored() {
		$change = static function () {
			return array(
				'kind' => 'plugin',
				'slug' => 'other',
			);
		};
		add_filter( 'perfnotices_sources', $change );
		$this->assertSame( $this->plugin( 'other' ), SourceResolver::resolve( 'perfnotices_lab_print_saved' ) );
		remove_filter( 'perfnotices_sources', $change );

		add_filter( 'perfnotices_sources', '__return_empty_array' );
		$this->assertSame( $this->plugin( 'fixture-notice-callables' ), SourceResolver::resolve( 'perfnotices_lab_print_saved' ) );
		remove_filter( 'perfnotices_sources', '__return_empty_array' );

		$bad = static function () {
			return array( 'kind' => 'bogus' );
		};
		add_filter( 'perfnotices_sources', $bad );
		$this->assertSame( $this->plugin( 'fixture-notice-callables' ), SourceResolver::resolve( 'perfnotices_lab_print_saved' ) );
	}

	public function test_the_same_file_is_resolved_once() {
		for ( $i = 0; $i < 30; $i++ ) {
			SourceResolver::resolve( 'perfnotices_lab_print_saved' );
			SourceResolver::resolve( array( 'Perfnotices_Lab_Callables', 'print_static' ) );
		}
		$this->assertSame( 1, SourceResolver::cache_size() );
	}

	public function test_labels() {
		$this->assertSame( 'Fixture notice callables', SourceResolver::label( $this->plugin( 'fixture-notice-callables' ) ) );
		$this->assertSame( 'Removed plugin (gone-plugin)', SourceResolver::label( $this->plugin( 'gone-plugin' ) ) );
		$this->assertSame(
			'WordPress',
			SourceResolver::label(
				array(
					'kind' => 'core',
					'slug' => '',
				)
			)
		);
		$this->assertSame(
			'Removed theme (gone-theme)',
			SourceResolver::label(
				array(
					'kind' => 'theme',
					'slug' => 'gone-theme',
				)
			)
		);
		$this->assertSame(
			'Unknown source',
			SourceResolver::label(
				array(
					'kind' => 'unknown',
					'slug' => '',
				)
			)
		);
	}
}
