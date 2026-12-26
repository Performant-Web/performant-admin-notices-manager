<?php
/**
 * Plugin Name: Fixture notice exit
 * Description: Test-only fixture: prints a notice and calls exit, only when asked (never shipped).
 * Version: 1.0.0
 *
 * @package PerformantNoticeLab
 */

add_action( 'admin_notices', 'perfnotices_lab_print_exit' );

/** Print the notice, then exit, only on a request with perfnotices_lab_exit=1. */
function perfnotices_lab_print_exit() {
	if ( empty( $_GET['perfnotices_lab_exit'] ) || '1' !== $_GET['perfnotices_lab_exit'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test-only switch.
		return;
	}
	echo '<div class="notice notice-info"><p>Fixture exit notice</p></div>';
	exit;
}
