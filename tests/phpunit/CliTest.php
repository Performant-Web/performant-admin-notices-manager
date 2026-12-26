<?php
/**
 * Cli: row building, id check and show-all.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Cli;
use Performant\AdminNoticesManager\CliSettings;
use Performant\AdminNoticesManager\SourceResolver;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\Store;
use WP_UnitTestCase;

/**
 * Covers the methods behind `wp admin-notices`, without a WP-CLI process.
 */
class CliTest extends WP_UnitTestCase {

	private function hold( int $user_id, string $text, int $first_seen ): string {
		$hash  = hash( 'sha256', $text );
		$id    = substr( $hash, 0, 12 );
		$entry = array(
			'id'         => $id,
			'hash'       => $hash,
			'source'     => array(
				'kind' => 'plugin',
				'slug' => 'x',
			),
			'type'       => 'info',
			'markup'     => '<div class="notice"><p>' . $text . '</p></div>',
			'url'        => 'index.php',
			'first_seen' => $first_seen,
			'truncated'  => false,
		);
		$held  = get_user_meta( $user_id, $GLOBALS['wpdb']->get_blog_prefix() . Store::HELD, true );
		$held  = is_array( $held ) ? $held : array( 'notices' => array() );

		$held['notices'][ $id ] = $entry;
		update_user_meta( $user_id, $GLOBALS['wpdb']->get_blog_prefix() . Store::HELD, $held );
		return $id;
	}

	public function test_rows_are_ordered_and_cut() {
		$user = self::factory()->user->create();
		$late = $this->hold( $user, 'Later', 2000 );
		$long = $this->hold( $user, str_repeat( 'word ', 40 ), 1000 );

		$rows = ( new Cli() )->rows( new Store( false ), $user );

		$this->assertSame( array( $long, $late ), array_column( $rows, 'id' ) );
		$this->assertSame( array( 'id', 'source', 'type', 'first_seen', 'text' ), array_keys( $rows[0] ) );
		$this->assertSame( 80, strlen( $rows[0]['text'] ) );
		$this->assertSame( '1970-01-01 00:16:40', $rows[0]['first_seen'] );
		$this->assertSame( 'Later', $rows[1]['text'] );
	}

	public function test_unknown_id_among_known_ids_dismisses_nothing() {
		$user  = self::factory()->user->create();
		$known = $this->hold( $user, 'Known', 1000 );
		$other = $this->hold( $user, 'Other', 2000 );
		$store = new Store( false );

		$error = ( new Cli() )->dismiss_ids( $store, $user, array( $known, 'nope' ) );

		$this->assertSame( 'No held notice with id nope.', $error );
		$this->assertSame( 2, $store->count( $user ) );
		$this->assertSame( array(), $store->dismissed( $user ) );
		$this->assertArrayHasKey( $known, $store->held( $user ) );
		$this->assertArrayHasKey( $other, $store->held( $user ) );
	}

	public function test_same_id_twice_dismisses_it_once() {
		$user  = self::factory()->user->create();
		$known = $this->hold( $user, 'Known', 1000 );
		$store = new Store( false );

		$error = ( new Cli() )->dismiss_ids( $store, $user, array( $known, $known ) );

		$this->assertNull( $error );
		$this->assertSame( 0, $store->count( $user ) );
		$this->assertCount( 1, $store->dismissed( $user ) );
	}

	public function test_show_all_sets_and_clears_keeping_other_keys() {
		update_option(
			Settings::OPTION,
			array(
				'show_all'    => false,
				'keep_errors' => false,
				'keep_data'   => false,
			)
		);
		Cli::set_show_all( true );
		$this->assertTrue( Settings::get()['show_all'] );
		Cli::set_show_all( false );
		$this->assertFalse( Settings::get()['show_all'] );
		$this->assertFalse( Settings::get()['keep_errors'] );
	}

	private function lab( bool $on ) {
		if ( $on ) {
			perfnotices_lab_install( array( 'fixture-notice-info' ) );
			SourceResolver::reset_cache();
			wp_cache_delete( 'plugins', 'plugins' );
		} else {
			perfnotices_lab_remove();
		}
	}

	public function test_rule_set_keep_and_collect() {
		$this->lab( true );
		$cli = new CliSettings();

		$this->assertNull( $cli->set_rule( 'plugin:fixture-notice-info', 'keep' ) );
		$rows = $cli->rule_rows();
		$this->assertSame( 'plugin:fixture-notice-info', $rows[0]['source'] );
		$this->assertSame( 'keep', $rows[0]['rule'] );
		$this->assertSame( array( 'source', 'label', 'rule' ), array_keys( $rows[0] ) );

		$this->assertNull( $cli->set_rule( 'plugin:fixture-notice-info', 'collect' ) );
		$this->assertSame( array(), $cli->rule_rows() );
		$this->lab( false );
	}

	public function test_bad_rules_fail_and_change_nothing() {
		$this->lab( true );
		$cli = new CliSettings();
		foreach ( array( array( 'core:x', 'keep' ), array( 'unknown', 'keep' ), array( 'plugin:not-installed', 'keep' ), array( 'plugin:fixture-notice-info', 'hide' ), array( 'nonsense', 'keep' ) ) as $case ) {
			$this->assertNotNull( $cli->set_rule( $case[0], $case[1] ), $case[0] . ' ' . $case[1] );
		}
		$this->assertSame( array(), $cli->rule_rows() );
		$this->lab( false );
	}

	public function test_a_201st_rule_fails() {
		$this->lab( true );
		$rules = array();
		for ( $i = 0; $i < 200; $i++ ) {
			$rules[ 'plugin:p' . $i ] = array(
				'rule'  => 'keep',
				'label' => 'P' . $i,
			);
		}
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'source_rules' => $rules ) ) );
		$cli = new CliSettings();

		$this->assertSame( 'At most 200 rules.', $cli->set_rule( 'plugin:fixture-notice-info', 'keep' ) );
		$this->assertCount( 200, $cli->rule_rows() );
		$this->assertNull( $cli->set_rule( 'plugin:p5', 'collect' ), 'a removed plugin can still be collected' );
		$this->assertCount( 199, $cli->rule_rows() );
		$this->lab( false );
	}

	public function test_rule_label_is_stored_as_the_settings_screen_stores_it() {
		$slug   = 'perfnotices-label-probe';
		$file   = WP_PLUGIN_DIR . '/' . $slug . '.php';
		$header = "<?php\n/*\nPlugin Name: <b>Bold</b> " . str_repeat( 'x', 250 ) . "\n*/\n";
		file_put_contents( $file, $header ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Throwaway single-file plugin for the test.
		wp_clean_plugins_cache();
		try {
			$this->assertNull( ( new CliSettings() )->set_rule( 'plugin:' . $slug, 'keep' ) );
			$stored = get_option( Settings::OPTION )['source_rules'][ 'plugin:' . $slug ]['label'];
			$this->assertStringNotContainsString( '<', $stored );
			$this->assertLessThanOrEqual( 200, mb_strlen( $stored ) );
		} finally {
			wp_delete_file( $file );
			wp_clean_plugins_cache();
			delete_option( Settings::OPTION );
		}
	}

	public function test_roles_set_stores_the_same_roles_the_settings_screen_reads() {
		$cli = new CliSettings();
		$this->assertNull( $cli->set_roles( 'editor' ) );
		$this->assertSame( Settings::v02()['capture_roles'], get_option( Settings::OPTION )['capture_roles'] );
	}

	public function test_roles_set_adds_administrator() {
		$cli = new CliSettings();
		$this->assertNull( $cli->set_roles( 'editor,author' ) );
		$roles = Settings::v02()['capture_roles'];
		sort( $roles );
		$this->assertSame( array( 'administrator', 'author', 'editor' ), $roles );
	}

	public function test_roles_set_with_unknown_role_fails_and_changes_nothing() {
		$cli = new CliSettings();
		$cli->set_roles( 'editor' );
		$before = get_option( Settings::OPTION );

		$error = $cli->set_roles( 'editor,ghost' );

		$this->assertStringContainsString( 'ghost', (string) $error );
		$this->assertSame( $before, get_option( Settings::OPTION ) );
	}
}
