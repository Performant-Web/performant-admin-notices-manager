<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\AdminNoticesManager
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfnotices_like  = '%' . $wpdb->esc_like( 'perfnotices' ) . '%';
$perfnotices_found = array();
$perfnotices_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfnotices_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfnotices_found[] = $where . ':' . $name;
	}
};

$perfnotices_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfnotices_sites as $perfnotices_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfnotices_site );
	}
	$perfnotices_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfnotices_like ) );
	$perfnotices_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfnotices_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfnotices_hooks ) {
		foreach ( array_keys( (array) $perfnotices_hooks ) as $perfnotices_hook ) {
			if ( false !== strpos( (string) $perfnotices_hook, 'perfnotices' ) ) {
				$perfnotices_found[] = 'cron:' . $perfnotices_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfnotices_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfnotices' ) . '%' ) );
	$perfnotices_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfnotices_groups ) ) ) ) {
		$perfnotices_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfnotices_groups} WHERE slug LIKE %s", $perfnotices_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfnotices_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfnotices_like ) );
}
$perfnotices_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfnotices_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfnotices*' ) as $perfnotices_path ) {
	$perfnotices_found[] = 'uploads:' . basename( (string) $perfnotices_path );
}

$perfnotices_found = array_values( array_unique( $perfnotices_found ) );
sort( $perfnotices_found );
echo wp_json_encode( $perfnotices_found );
