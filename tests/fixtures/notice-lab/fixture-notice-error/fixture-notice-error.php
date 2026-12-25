<?php
/**
 * Plugin Name: Fixture notice error
 * Description: Test-only fixture: prints a error notice (never shipped).
 * Version: 1.0.0
 *
 * @package PerformantNoticeLab
 */

add_action( 'admin_notices', 'perfnotices_lab_print_error' );

/** Print the error fixture notice. */
function perfnotices_lab_print_error() {
	echo '<div class="notice notice-error"><p>Fixture error notice</p></div>';
}
