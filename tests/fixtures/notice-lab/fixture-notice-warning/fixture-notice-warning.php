<?php
/**
 * Plugin Name: Fixture notice warning
 * Description: Test-only fixture: prints a warning notice (never shipped).
 * Version: 1.0.0
 *
 * @package PerformantNoticeLab
 */

add_action( 'admin_notices', 'perfnotices_lab_print_warning' );

/** Print the warning fixture notice. */
function perfnotices_lab_print_warning() {
	echo '<div class="notice notice-warning"><p>Fixture warning notice</p></div>';
}
