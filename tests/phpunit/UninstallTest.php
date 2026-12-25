<?php
/**
 * Uninstall: the leftover scan finds nothing unless "Keep data on uninstall" is on (SPEC §14, F7, §12).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Lifecycle;
use Performant\AdminNoticesManager\Settings;
use Performant\AdminNoticesManager\Store;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The leftover scan reads the tables directly.

/**
 * Covers Lifecycle::uninstall().
 */
class UninstallTest extends WP_UnitTestCase {

	/**
	 * Store settings, the version, and held and dismissed lists (site and global) for two users on the current site.
	 *
	 * @param bool $keep_data The keep_data setting.
	 * @return int[] The users.
	 */
	private function seed( bool $keep_data ): array {
		global $wpdb;
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'keep_data' => $keep_data ) ), false );
		update_option( Lifecycle::VERSION_OPTION, Lifecycle::SCHEMA_VERSION, false );
		$users = self::factory()->user->create_many( 2 );
		foreach ( $users as $user ) {
			foreach ( array( $wpdb->get_blog_prefix(), '' ) as $prefix ) {
				update_user_meta( $user, $prefix . Store::HELD, array( 'notices' => array( 'x' => array( 'id' => 'x' ) ) ) );
				update_user_meta( $user, $prefix . Store::DISMISSED, array( str_repeat( 'a', 64 ) => 1000 ) );
			}
		}
		return $users;
	}

	/**
	 * The leftover scan of tests/e2e/fixtures/leftovers.php, for the tables a test can write.
	 *
	 * @return string[]
	 */
	private function leftovers(): array {
		global $wpdb;
		$like  = '%' . $wpdb->esc_like( 'perfnotices' ) . '%';
		$found = array();
		$sites = is_multisite() ? get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) : array( get_current_blog_id() );
		foreach ( $sites as $site ) {
			if ( is_multisite() ) {
				switch_to_blog( (int) $site );
			}
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ) as $name ) {
				$found[] = 'option:' . $site . ':' . $name;
			}
			if ( is_multisite() ) {
				restore_current_blog();
			}
		}
		if ( is_multisite() ) {
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $like ) ) as $name ) {
				$found[] = 'sitemeta:' . $name;
			}
		}
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like ) ) as $name ) {
			$found[] = 'usermeta:' . $name;
		}
		sort( $found );
		return $found;
	}

	public function test_uninstall_leaves_nothing_behind() {
		$this->seed( false );
		$this->assertNotEmpty( $this->leftovers() );

		Lifecycle::uninstall();

		$this->assertSame( array(), $this->leftovers() );
	}

	public function test_keep_data_keeps_everything() {
		$this->seed( true );
		$before = $this->leftovers();

		Lifecycle::uninstall();

		wp_cache_flush();
		$this->assertSame( $before, $this->leftovers() );
		$this->assertTrue( get_option( Settings::OPTION )['keep_data'] );
	}

	public function test_keep_data_must_be_a_real_boolean() {
		$this->seed( false );
		update_option( Settings::OPTION, array( 'keep_data' => 'yes' ), false );

		Lifecycle::uninstall();

		$this->assertSame( array(), $this->leftovers() );
	}

	public function test_multisite_keeps_only_the_keeping_sites_data() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite pass only.' );
		}
		global $wpdb;
		$users = $this->seed( false );
		$other = self::factory()->blog->create();
		switch_to_blog( $other );
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'keep_data' => true ) ), false );
		update_option( Lifecycle::VERSION_OPTION, Lifecycle::SCHEMA_VERSION, false );
		$other_prefix = $wpdb->get_blog_prefix();
		foreach ( $users as $user ) {
			update_user_meta( $user, $other_prefix . Store::HELD, array( 'notices' => array() ) );
			update_user_meta( $user, $other_prefix . Store::DISMISSED, array() );
		}
		restore_current_blog();

		Lifecycle::uninstall();

		$expected = array(
			'option:' . $other . ':' . Lifecycle::VERSION_OPTION,
			'option:' . $other . ':' . Settings::OPTION,
			'usermeta:' . $other_prefix . Store::DISMISSED,
			'usermeta:' . $other_prefix . Store::HELD,
		);
		sort( $expected );
		$this->assertSame( $expected, $this->leftovers() );
	}

	public function test_global_lists_stay_when_the_main_site_keeps_data() {
		$this->seed( true );
		Lifecycle::uninstall();
		$this->assertContains( 'usermeta:' . Store::HELD, $this->leftovers() );
		$this->assertContains( 'usermeta:' . Store::DISMISSED, $this->leftovers() );
	}
}
