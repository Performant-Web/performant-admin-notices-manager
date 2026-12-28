<?php
/**
 * Panel: the Notices screen.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Panel;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\ShowAll;
use Performant\AdminNoticesManager\SourceResolver;
use Performant\AdminNoticesManager\Store;
use WP_UnitTestCase;

/**
 * Covers the held list as rendered.
 */
class PanelTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		update_option( Settings::OPTION, Settings::defaults() );
		ShowAll::reset();
		SourceResolver::reset_cache();
		$_GET = array();
		set_current_screen( 'dashboard' );
	}

	public function tear_down() {
		ShowAll::reset();
		$_GET = array();
		// The network-admin test sets the screen; reset it so no later test inherits it.
		set_current_screen( 'dashboard' );
		parent::tear_down();
	}

	private function user( $role = 'administrator' ) {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $id );
		return $id;
	}

	private function notice( $n, $slug, $markup, $first_seen, $url = 'index.php' ) {
		$hash = hash( 'sha256', "n$n" . $markup );
		return array(
			'id'         => substr( $hash, 0, 12 ),
			'hash'       => $hash,
			'source'     => array(
				'kind' => 'plugin',
				'slug' => $slug,
			),
			'type'       => 'info',
			'markup'     => $markup,
			'url'        => $url,
			'first_seen' => $first_seen,
			'truncated'  => false,
		);
	}

	private function hold( $user_id, array $notices, $dropped = 0 ) {
		global $wpdb;
		$list = array();
		foreach ( $notices as $notice ) {
			$list[ $notice['id'] ] = $notice;
		}
		update_user_meta(
			$user_id,
			$wpdb->get_blog_prefix() . Store::HELD,
			array(
				'notices' => $list,
				'dropped' => $dropped,
				'archive' => array(),
				'seen'    => array(),
			)
		);
	}

	private function render() {
		ob_start();
		( new Panel() )->render();
		return ob_get_clean();
	}

	public function test_groups_in_order_of_oldest_notice_with_count_and_dismiss_forms() {
		$user = $this->user();
		$a    = $this->notice( 1, 'plugin-b', '<div class="notice"><p>B first</p></div>', 100 );
		$b    = $this->notice( 2, 'plugin-a', '<div class="notice"><p>A</p></div>', 200 );
		$c    = $this->notice( 3, 'plugin-b', '<div class="notice"><p>B second</p></div>', 300 );
		$this->hold( $user, array( $b, $c, $a ) );

		$html = $this->render();

		$this->assertSame( 8, substr_count( $html, '<h2>' ) ); // Two groups, Recently dismissed, What we cannot catch, Copy diagnostics, Plugins and themes, Who gets a collected view, Appearance (Settings has an id).
		$this->assertLessThan( strpos( $html, 'plugin-a' ), strpos( $html, 'plugin-b' ) );
		$this->assertSame( 3, substr_count( $html, 'class="perfnotices-notice"' ) );
		$this->assertStringContainsString( '3 notices are held.', $html );
		$this->assertSame( 1, substr_count( $html, '<h2>' . esc_html( SourceResolver::label( $a['source'] ) ) . ' (2)</h2>' ) );
		$this->assertSame( 1, substr_count( $html, '<h2>' . esc_html( SourceResolver::label( $b['source'] ) ) . ' (1)</h2>' ) );
		$this->assertSame( 3, substr_count( $html, 'value="perfnotices_dismiss"' ) );
		$this->assertStringContainsString( 'name="id" value="' . $a['id'] . '"', $html );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
		preg_match( '/name="_wpnonce" value="([^"]+)"/', $html, $m );
		$this->assertNotFalse( wp_verify_nonce( $m[1], 'perfnotices_dismiss' ) );
	}

	public function test_newest_order_is_one_list_with_source_on_each_notice() {
		$user = $this->user();
		$t1   = $this->notice( 1, 'plugin-b', '<div class="notice"><p>Oldest note</p></div>', 100 );
		$t2   = $this->notice( 2, 'plugin-a', '<div class="notice"><p>Middle note</p></div>', 200 );
		$t3   = $this->notice( 3, 'plugin-b', '<div class="notice"><p>Newest note</p></div>', 300 );
		$this->hold( $user, array( $t2, $t1, $t3 ) );

		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'order' => 'newest' ) ) );
		$html = $this->render();

		$this->assertSame( 6, substr_count( $html, '<h2>' ) ); // No source headings: Recently dismissed, What we cannot catch, Copy diagnostics, Plugins and themes, Who gets a collected view, Appearance.
		$this->assertLessThan( strpos( $html, 'Middle note' ), strpos( $html, 'Newest note' ) );
		$this->assertLessThan( strpos( $html, 'Oldest note' ), strpos( $html, 'Middle note' ) );
		$label_b = '<p><strong>' . SourceResolver::label( $t1['source'] ) . '</strong></p>';
		$label_a = '<p><strong>' . SourceResolver::label( $t2['source'] ) . '</strong></p>';
		$this->assertSame( 2, substr_count( $html, $label_b ) );
		$this->assertSame( 1, substr_count( $html, $label_a ) );
		$this->assertStringContainsString( '3 notices are held.', $html );
		$this->assertSame( 3, substr_count( $html, 'value="perfnotices_dismiss"' ) );

		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'order' => 'source' ) ) );
		$this->assertSame( 8, substr_count( $this->render(), '<h2>' ) );
	}

	public function test_newest_order_breaks_ties_by_id() {
		$user = $this->user();
		$a    = $this->notice( 1, 'plugin-a', '<div class="notice"><p>Tie A</p></div>', 100 );
		$b    = $this->notice( 2, 'plugin-a', '<div class="notice"><p>Tie B</p></div>', 100 );
		$this->hold( $user, array( $a, $b ) );
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'order' => 'newest' ) ) );

		$html  = $this->render();
		$first = strcmp( $a['id'], $b['id'] ) < 0 ? 'Tie A' : 'Tie B';
		$last  = 'Tie A' === $first ? 'Tie B' : 'Tie A';
		$this->assertLessThan( strpos( $html, $last ), strpos( $html, $first ) );
	}

	public function test_script_is_removed_and_origin_link_shown_only_then() {
		$user  = $this->user();
		$bad   = $this->notice( 1, 'plugin-a', '<div class="notice"><p>Bad</p><script>alert(1)</script></div>', 100, 'plugins.php?x=1' );
		$plain = $this->notice( 2, 'plugin-a', '<div class="notice"><p>Plain</p></div>', 200 );
		$this->hold( $user, array( $bad, $plain ) );

		$html = $this->render();

		$this->assertStringNotContainsString( 'alert(1)', $html );
		$this->assertSame( 1, substr_count( $html, 'are not shown here' ) );
		$this->assertSame( 1, substr_count( $html, 'Open where it came from' ) );
		$this->assertStringContainsString( 'href="' . esc_url( admin_url( 'plugins.php?x=1' ) ) . '"', $html );
	}

	public function test_sixty_arrivals_list_fifty_and_dismiss_the_ten_oldest() {
		global $wpdb;
		$user   = $this->user();
		$key    = $wpdb->get_blog_prefix() . Store::HELD;
		$arrive = static function ( $from, $to ) {
			$store = new Store();
			for ( $i = $from; $i < $to; $i++ ) {
				$markup = sprintf( '<div class="notice notice-info"><p>Arrival %02d</p></div>', $i );
				$hash   = hash( 'sha256', $markup );
				$store->collect(
					array(
						'hash'   => $hash,
						'hook'   => 'admin_notices',
						'type'   => 'info',
						'markup' => $markup,
						'source' => array(
							'kind' => 'plugin',
							'slug' => 'plugin-a',
						),
					)
				);
			}
			$store->flush();
		};
		$arrive( 0, 10 );
		// Make the first ten clearly the oldest.
		$data = get_user_meta( $user, $key, true );
		$n    = 0;
		foreach ( $data['notices'] as $id => $entry ) {
			$data['notices'][ $id ]['first_seen'] = 100 + $n++;
		}
		update_user_meta( $user, $key, $data );
		$arrive( 10, 60 );

		$html  = $this->render();
		$store = new Store();
		$this->assertSame( 50, $store->count( $user ) );
		$this->assertStringContainsString( '10 older notices were dismissed', $html );
		$oldest = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$oldest[] = hash( 'sha256', sprintf( '<div class="notice notice-info"><p>Arrival %02d</p></div>', $i ) );
		}
		$this->assertEqualsCanonicalizing( $oldest, array_keys( $store->dismissed( $user ) ) );
		$listed = array_column( $store->held( $user ), 'hash' );
		$this->assertSame( array(), array_intersect( $oldest, $listed ) );
		foreach ( $store->held( $user ) as $notice ) {
			$this->assertStringContainsString( $notice['id'], $html );
		}
	}

	public function test_inline_class_added_empty_state_and_dropped_line() {
		$user  = $this->user();
		$empty = $this->render();
		$this->assertStringContainsString( 'Nothing is held.', $empty );
		$this->assertDoesNotMatchRegularExpression( '/<h2>[^<]* \(\d+\)<\/h2>/', $empty );

		$this->hold( $user, array( $this->notice( 1, 'plugin-a', '<div class="notice notice-info is-dismissible"><p>Hi</p></div>', 100 ) ), 10 );
		$html = $this->render();
		$this->assertMatchesRegularExpression( '/<div class="[^"]*\binline\b[^"]*"[^>]*><p>Hi/', $html );
		$this->assertStringContainsString( '10 older notices were dismissed', $html );
	}

	public function test_paused_box_names_the_cause() {
		$this->user();
		$this->assertStringNotContainsString( 'Capture is paused', $this->render() );

		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'show_all' => true ) ) );
		ShowAll::reset();
		$this->assertStringContainsString( 'Show everything is on in the settings below', $this->render() );

		update_option( Settings::OPTION, Settings::defaults() );
		$_GET['perfnotices_show_all'] = '1';
		ShowAll::reset();
		$this->assertStringContainsString( 'perfnotices_show_all=1', $this->render() );
	}

	public function test_each_user_sees_only_their_own_list() {
		$admin = $this->user();
		$this->hold( $admin, array( $this->notice( 1, 'plugin-a', '<div class="notice"><p>Admin only</p></div>', 100 ) ) );
		$editor = $this->user( 'editor' );
		$this->hold( $editor, array( $this->notice( 2, 'plugin-a', '<div class="notice"><p>Editor only</p></div>', 100 ) ) );

		$html = $this->render();
		$this->assertStringContainsString( 'Editor only', $html );
		$this->assertStringNotContainsString( 'Admin only', $html );
	}

	public function test_fifty_notices_cost_at_most_five_queries() {
		global $wpdb;
		$user = $this->user();
		$list = array();
		for ( $i = 0; $i < 50; $i++ ) {
			$list[] = $this->notice( $i, 'plugin-' . ( $i % 5 ), '<div class="notice"><p>Notice ' . $i . '</p></div>', 100 + $i );
		}
		$this->hold( $user, $list );
		wp_cache_flush();
		// Core has these in memory before any admin page prints (menu capability checks, theme loading): not ours to count.
		// The real-request proof, with no warm-up, is "our panel with 50 held notices: ≤ 5 queries of ours" in
		// tests/e2e/org/panel-budget.spec.ts, which counts only the queries our classes make.
		current_user_can( 'manage_options' );
		wp_get_theme();
		get_site_option( 'active_sitewide_plugins' );

		$before = $wpdb->num_queries;
		$start  = microtime( true );
		$this->render();
		$ms = ( microtime( true ) - $start ) * 1000;
		fwrite( STDERR, sprintf( "\nPanel render, 50 notices: %.1f ms\n", $ms ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Timing is printed for the nightly run.

		$this->assertLessThanOrEqual( 5, $wpdb->num_queries - $before );
	}

	public function test_recently_dismissed_has_restore_forms_or_says_nothing() {
		global $wpdb;
		$user = $this->user();
		$this->assertStringContainsString( 'Nothing was dismissed recently.', $this->render() );

		$a = $this->notice( 1, 'plugin-a', '<div class="notice"><p>Gone A</p></div>', 100 );
		$b = $this->notice( 2, 'plugin-a', '<div class="notice"><p>Gone B</p></div>', 200 );
		update_user_meta(
			$user,
			$wpdb->get_blog_prefix() . Store::HELD,
			array(
				'notices' => array(),
				'dropped' => 0,
				'archive' => array(
					$a['hash'] => $a,
					$b['hash'] => $b,
				),
				'seen'    => array(),
			)
		);
		update_user_meta(
			$user,
			$wpdb->get_blog_prefix() . Store::DISMISSED,
			array(
				$a['hash'] => time() - 50,
				$b['hash'] => time() - 10,
			)
		);

		$html = $this->render();

		$this->assertStringContainsString( 'Recently dismissed', $html );
		$this->assertStringNotContainsString( 'Nothing was dismissed recently.', $html );
		$this->assertSame( 2, substr_count( $html, 'value="perfnotices_restore"' ) );
		$this->assertStringContainsString( 'name="hash" value="' . $a['hash'] . '"', $html );
		$this->assertStringContainsString( 'Gone B', $html );
		preg_match( '/name="_wpnonce" value="([^"]+)"/', $html, $m );
		$this->assertNotFalse( wp_verify_nonce( $m[1], 'perfnotices_restore' ) );
	}

	public function test_what_we_cannot_catch_is_always_shown() {
		$this->user();
		$html = $this->render();
		$this->assertStringContainsString( 'What we cannot catch', $html );
		foreach ( array(
			'Some notices still show on their own screen, because they are not printed where this plugin can collect them:',
			'Notices printed outside the four notice hooks (for example during admin_init, in admin_head or in the footer).',
			'Notices added by JavaScript after the page loads.',
			'Notices in the block editor&#039;s own notice area.',
			'WordPress&#039;s own update, security and Site Health notices, error notices (unless you change the setting), and the message after your own action stay where they are on purpose.',
			'To see every notice where it was printed, add ?perfnotices_show_all=1 to the address of any admin screen.',
		) as $sentence ) {
			$this->assertStringContainsString( $sentence, $html );
		}
	}

	public function test_administrator_sees_the_settings_form() {
		$this->user();
		$html = $this->render();
		$this->assertStringContainsString( 'action="options.php"', $html );
		$this->assertStringContainsString( "name='option_page' value='perfnotices'", $html );
		foreach ( array( 'show_all', 'keep_errors', 'keep_data' ) as $key ) {
			$this->assertStringContainsString( 'name="perfnotices_settings[' . $key . ']"', $html );
		}
		$this->assertMatchesRegularExpression( '/name="perfnotices_settings\[keep_errors\]" value="1"\s+checked/', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="perfnotices_settings\[show_all\]" value="1"\s+checked/', $html );
	}

	public function test_editor_sees_no_settings_form() {
		$this->user( 'editor' );
		$this->assertStringNotContainsString( 'options.php', $this->render() );
	}

	public function test_network_admin_has_no_settings_form() {
		$this->user();
		set_current_screen( 'dashboard-network' );
		$this->assertTrue( is_network_admin() );
		$this->assertStringNotContainsString( 'options.php', $this->render() );
	}
}
