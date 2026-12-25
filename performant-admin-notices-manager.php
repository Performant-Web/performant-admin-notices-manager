<?php
/**
 * Plugin Name:       Performant Admin Notices Manager
 * Description:       Gathers other plugins' admin notices into one screen with a count, instead of on every page. Core's update and security notices stay where they are.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-admin-notices-manager
 *
 * @package Performant\AdminNoticesManager
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFNOTICES_VERSION', '0.1.0' );
define( 'PERFNOTICES_FILE', __FILE__ );
define( 'PERFNOTICES_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\AdminNoticesManager\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\AdminNoticesManager\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\AdminNoticesManager\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\AdminNoticesManager\Plugin::class, 'boot' ) );
register_activation_hook( __FILE__, array( Performant\AdminNoticesManager\Plugin::class, 'activate' ) );
