<?php
/**
 * Test-only helper: install, load and remove the notice-lab fixtures (SPEC §8, §12). Never shipped.
 *
 * Usable from PHPUnit and from `wp eval-file`. Fixtures must sit in real wp-content folders so that
 * attribution by file path is tested on real paths.
 *
 * @package Performant\AdminNoticesManager
 */

// phpcs:disable WordPress.WP.AlternativeFunctions,WordPress.Security.EscapeOutput -- Test helper working on folders.

/** Fixture plugin slugs. */
function perfnotices_lab_plugin_slugs() {
	return array(
		'fixture-notice-info',
		'fixture-notice-warning',
		'fixture-notice-error',
		'fixture-notice-network',
		'fixture-notice-admin-init',
		'fixture-notice-admins-only',
		'fixture-notice-callables',
		'fixture-notice-exit',
	);
}

/** Fixture theme slugs. */
function perfnotices_lab_theme_slugs() {
	return array( 'fixture-notice-theme' );
}

/** Where a fixture slug lives once installed. */
function perfnotices_lab_target( $slug ) {
	$root = in_array( $slug, perfnotices_lab_theme_slugs(), true ) ? get_theme_root() : WP_PLUGIN_DIR;
	return $root . '/' . $slug;
}

/** Copy a folder recursively. */
function perfnotices_lab_copy( $from, $to ) {
	wp_mkdir_p( $to );
	foreach ( scandir( $from ) as $name ) {
		if ( '.' === $name || '..' === $name ) {
			continue;
		}
		if ( is_dir( "$from/$name" ) ) {
			perfnotices_lab_copy( "$from/$name", "$to/$name" );
		} else {
			copy( "$from/$name", "$to/$name" );
		}
	}
}

/** Delete a folder recursively. */
function perfnotices_lab_delete( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	foreach ( scandir( $dir ) as $name ) {
		if ( '.' === $name || '..' === $name ) {
			continue;
		}
		is_dir( "$dir/$name" ) ? perfnotices_lab_delete( "$dir/$name" ) : unlink( "$dir/$name" );
	}
	rmdir( $dir );
}

/**
 * Copy the named fixtures into WP_PLUGIN_DIR / the theme root. Idempotent.
 *
 * @param string[] $slugs Fixture slugs.
 */
function perfnotices_lab_install( array $slugs ) {
	foreach ( $slugs as $slug ) {
		perfnotices_lab_delete( perfnotices_lab_target( $slug ) );
		perfnotices_lab_copy( __DIR__ . '/notice-lab/' . $slug, perfnotices_lab_target( $slug ) );
	}
}

/**
 * Load the named fixtures in this request. PHPUnit resets hooks after every test, which also removes the
 * fixtures' callbacks, so the first load records what each fixture hooked and later loads add it back.
 *
 * @param string[] $slugs Fixture slugs.
 */
function perfnotices_lab_load( array $slugs ) {
	static $recorded = array();
	foreach ( $slugs as $slug ) {
		if ( isset( $recorded[ $slug ] ) ) {
			foreach ( $recorded[ $slug ] as list( $hook, $callback, $priority, $args ) ) {
				add_filter( $hook, $callback, $priority, $args );
			}
			continue;
		}
		$before = perfnotices_lab_hooked();
		$file   = in_array( $slug, perfnotices_lab_theme_slugs(), true ) ? 'functions.php' : $slug . '.php';
		require_once perfnotices_lab_target( $slug ) . '/' . $file;
		$recorded[ $slug ] = array_values( array_diff_key( perfnotices_lab_hooked(), $before ) );
	}
}

/** Every registered callback, keyed by hook, priority and callback id. */
function perfnotices_lab_hooked() {
	global $wp_filter;
	$all = array();
	foreach ( $wp_filter as $hook => $filter ) {
		foreach ( $filter->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $item ) {
				$all[ "$hook|$priority|$id" ] = array( $hook, $item['function'], $priority, $item['accepted_args'] );
			}
		}
	}
	return $all;
}

/** Make core offer a newer WordPress, so update_nag() prints for administrators. */
function perfnotices_lab_offer_core_update() {
	$offer = (object) array(
		'response'        => 'upgrade',
		'download'        => 'https://downloads.wordpress.org/release/wordpress-99.0.zip',
		'locale'          => 'en_US',
		'current'         => '99.0',
		'version'         => '99.0',
		'php_version'     => '7.4',
		'mysql_version'   => '5.5',
		'new_bundled'     => '99.0',
		'partial_version' => '',
	);
	set_site_transient(
		'update_core',
		(object) array(
			'updates'         => array( $offer ),
			'version_checked' => get_bloginfo( 'version' ),
			'last_checked'    => time(),
		)
	);
}

/** Delete every fixture folder and the update_core override. Idempotent. */
function perfnotices_lab_remove() {
	foreach ( array_merge( perfnotices_lab_plugin_slugs(), perfnotices_lab_theme_slugs() ) as $slug ) {
		perfnotices_lab_delete( perfnotices_lab_target( $slug ) );
	}
	delete_site_transient( 'update_core' );
	delete_option( 'perfnotices_lab_info_text' );
}
