<?php
/**
 * Cli: row building, id check and show-all.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Cli;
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
}
