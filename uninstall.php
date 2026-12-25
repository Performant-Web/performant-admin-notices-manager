<?php
/**
 * Uninstall: delete what the lifecycle registry lists, on every site, unless "Keep data on uninstall" is on (SPEC §14).
 *
 * @package Performant\AdminNoticesManager
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

// Below the minimum PHP the plugin never activated, so nothing was stored.
if ( version_compare( PHP_VERSION, Performant\AdminNoticesManager\Requirements::MIN_PHP, '<' ) ) {
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\AdminNoticesManager\Autoloader::register( __DIR__ . '/src' );
Performant\AdminNoticesManager\Lifecycle::uninstall();
