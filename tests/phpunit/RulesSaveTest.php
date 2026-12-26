<?php
/**
 * SettingsForm: the "Plugins and themes" section and its save handler (SPEC F10).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\SettingsForm;
use Performant\AdminNoticesManager\SourceResolver;
use RuntimeException;
use WP_UnitTestCase;

/**
 * Covers SettingsForm.
 */
class RulesSaveTest extends WP_UnitTestCase {

	/**
	 * Redirect target of the last request.
	 *
	 * @var string
	 */
	private $location = '';

	public function set_up() {
		parent::set_up();
		$_POST = array();
		$_GET  = array();
		SourceResolver::reset_cache();
		update_option( Settings::OPTION, Settings::defaults() );
		add_filter(
			'wp_redirect',
			function ( $location ) {
				$this->location = $location;
				throw new RuntimeException( 'redirect' );
			}
		);
		set_current_screen( 'dashboard' );
	}

	public function tear_down() {
		$_POST = array();
		$_GET  = array();
		parent::tear_down();
	}

	private function user( $role = 'administrator' ) {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $id );
		return $id;
	}

	private function see( $user_id, array $keys ) {
		global $wpdb;
		$seen = array();
		foreach ( $keys as $key ) {
			$seen[] = array(
				'source' => $key,
				'key'    => $key,
				'hook'   => 'admin_notices',
			);
		}
		update_user_meta(
			$user_id,
			$wpdb->get_blog_prefix() . 'perfnotices_held',
			array(
				'notices' => array(),
				'dropped' => 0,
				'archive' => array(),
				'seen'    => $seen,
			)
		);
	}

	private function post( array $rules, $nonce = true ) {
		$_POST = array( 'rules' => $rules );
		if ( $nonce ) {
			$_POST['_wpnonce'] = wp_create_nonce( 'perfnotices_save_rules' );
		}
		$this->location = '';
		try {
			( new SettingsForm() )->save();
		} catch ( RuntimeException $e ) {
			unset( $e );
		}
		return $this->location;
	}

	private function raw() {
		return serialize( get_option( Settings::OPTION ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Byte comparison.
	}

	private function section() {
		ob_start();
		SettingsForm::render();
		return ob_get_clean();
	}

	public function test_good_save_stores_exactly_the_keep_rows() {
		$user = $this->user();
		$this->see( $user, array( 'plugin:one', 'plugin:two', 'theme:three' ) );

		$to = $this->post(
			array(
				'plugin:one'  => 'keep',
				'plugin:two'  => 'collect',
				'theme:three' => 'keep',
			)
		);

		$this->assertStringContainsString( 'perfnotices_rules=saved', $to );
		$this->assertSame( array( 'plugin:one', 'theme:three' ), array_keys( Settings::v02()['source_rules'] ) );
		$this->assertSame( 'keep', Settings::v02()['source_rules']['plugin:one']['rule'] );
	}

	public function test_collect_removes_a_rule_even_for_a_removed_plugin() {
		$user = $this->user();
		$this->see( $user, array() );
		update_option(
			Settings::OPTION,
			array_merge(
				Settings::defaults(),
				array(
					'source_rules' => array(
						'plugin:gone' => array(
							'rule'  => 'keep',
							'label' => 'Gone',
						),
					),
				)
			)
		);
		$this->assertStringContainsString( 'Removed plugin (gone)', $this->section() );

		$this->post( array( 'plugin:gone' => 'collect' ) );

		$this->assertSame( array(), Settings::v02()['source_rules'] );
	}

	public function test_failures_change_nothing() {
		$user = $this->user();
		$this->see( $user, array( 'plugin:one' ) );
		$before = $this->raw();

		$this->assertStringContainsString( 'perfnotices_rules=nonce', $this->post( array( 'plugin:one' => 'keep' ), false ) );
		$this->assertStringContainsString( 'perfnotices_rules=invalid', $this->post( array( 'plugin:other' => 'keep' ) ) );
		$this->assertStringContainsString( 'perfnotices_rules=invalid', $this->post( array( 'plugin:one' => 'hide' ) ) );
		$this->assertStringContainsString( 'perfnotices_rules=invalid', $this->post( array( 'core:wordpress' => 'keep' ) ) );
		$this->assertSame( $before, $this->raw() );

		$this->user( 'editor' );
		$this->assertStringContainsString( 'perfnotices_rules=capability', $this->post( array( 'plugin:one' => 'keep' ) ) );
		$this->assertSame( $before, $this->raw() );
	}

	public function test_the_200th_rule_saves_and_the_201st_does_not() {
		$user  = $this->user();
		$rules = array();
		for ( $i = 1; $i <= 199; $i++ ) {
			$rules[ 'plugin:p' . $i ] = array(
				'rule'  => 'keep',
				'label' => 'P' . $i,
			);
		}
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'source_rules' => $rules ) ) );
		$this->see( $user, array( 'plugin:a', 'plugin:b' ) );

		$this->assertStringContainsString( 'perfnotices_rules=saved', $this->post( array( 'plugin:a' => 'keep' ) ) );
		$this->assertCount( 200, Settings::v02()['source_rules'] );
		$before = $this->raw();

		$this->assertStringContainsString( 'perfnotices_rules=too_many', $this->post( array( 'plugin:b' => 'keep' ) ) );
		$this->assertSame( $before, $this->raw() );
	}

	public function test_section_has_core_row_and_empty_state() {
		$this->user();

		$html = $this->section();

		$this->assertStringContainsString( 'Always where it is', $html );
		$this->assertStringContainsString( 'No plugin or theme has printed a notice yet.', $html );
		$this->assertStringNotContainsString( 'name="rules[', $html );
	}

	public function test_section_lists_seen_sources_by_label() {
		$user = $this->user();
		$this->see( $user, array( 'plugin:zeta', 'theme:alpha' ) );

		$html = $this->section();

		$this->assertStringContainsString( 'name="rules[plugin:zeta]"', $html );
		$this->assertStringNotContainsString( 'No plugin or theme has printed', $html );
		$this->assertStringNotContainsString( 'unknown', $html );
	}

	public function test_editor_sees_no_section() {
		$this->user( 'editor' );

		$this->assertStringNotContainsString( 'Plugins and themes', $this->section() );
	}

	public function test_editor_sees_the_failure_message() {
		$this->user( 'editor' );
		$_GET['perfnotices_rules'] = 'capability';

		$this->assertStringContainsString( 'Rules were not saved: you are not allowed to change these settings. Nothing was changed.', $this->section() );
	}

	private function post_raw( array $fields, $nonce = true ) {
		$_POST = $fields;
		if ( $nonce ) {
			$_POST['_wpnonce'] = wp_create_nonce( 'perfnotices_save_rules' );
		}
		$this->location = '';
		try {
			( new SettingsForm() )->save();
		} catch ( RuntimeException $e ) {
			unset( $e );
		}
		return $this->location;
	}

	public function test_roles_save_drops_unticked_and_keeps_administrator() {
		$this->user();

		$to = $this->post_raw( array( 'capture_roles' => array( 'author' ) ) );

		$this->assertStringContainsString( 'perfnotices_rules=saved', $to );
		$roles = Settings::v02()['capture_roles'];
		$this->assertContains( 'administrator', $roles );
		$this->assertContains( 'author', $roles );
		$this->assertNotContains( 'editor', $roles );
	}

	public function test_custom_role_is_listed_and_saves() {
		$this->user();
		add_role( 'perf_custom', 'Perf Custom' );

		$this->assertStringContainsString( 'Perf Custom', $this->section() );
		$this->post_raw( array( 'capture_roles' => array( 'administrator', 'perf_custom' ) ) );

		$this->assertSame( array( 'administrator', 'perf_custom' ), Settings::v02()['capture_roles'] );
	}

	public function test_appearance_save_redirects_to_the_new_parent() {
		$this->user();

		$to = $this->post_raw(
			array(
				'menu_parent'   => 'tools.php',
				'bubble_parent' => '0',
				'order'         => 'newest',
			)
		);

		$this->assertStringContainsString( 'tools.php?page=perfnotices', $to );
		$this->assertStringContainsString( 'perfnotices_rules=saved', $to );
		$v = Settings::v02();
		$this->assertSame( array( 'tools.php', false, 'newest' ), array( $v['menu_parent'], $v['bubble_parent'], $v['order'] ) );
	}

	public function test_bad_appearance_and_roles_change_nothing() {
		$this->user();
		$before = $this->raw();

		foreach ( array(
			array( 'capture_roles' => array( 'nope' ) ),
			array( 'menu_parent' => 'edit.php' ),
			array( 'order' => 'oldest' ),
			array( 'bubble_parent' => 'yes' ),
		) as $fields ) {
			$this->assertStringContainsString( 'perfnotices_rules=invalid', $this->post_raw( $fields ) );
		}
		$this->assertStringContainsString( 'perfnotices_rules=nonce', $this->post_raw( array( 'menu_parent' => 'tools.php' ), false ) );
		$this->user( 'editor' );
		$this->assertStringContainsString( 'perfnotices_rules=capability', $this->post_raw( array( 'menu_parent' => 'tools.php' ) ) );
		$this->assertSame( $before, $this->raw() );
	}

	public function test_sections_render() {
		$this->user();
		$html = $this->section();

		$this->assertStringContainsString( 'Always on, so someone can always see the held list', $html );
		$this->assertStringContainsString( 'Show the Notices screen under', $html );
		$this->assertStringContainsString( 'Newest first', $html );
	}
}
