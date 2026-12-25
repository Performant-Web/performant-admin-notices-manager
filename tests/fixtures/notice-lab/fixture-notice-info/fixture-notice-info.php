<?php
/**
 * Plugin Name: Fixture notice info
 * Description: Test-only fixture: prints a info notice (never shipped).
 * Version: 1.0.0
 *
 * @package PerformantNoticeLab
 */

add_action( 'admin_notices', 'perfnotices_lab_print_info' );

/** Print the info fixture notice. */
function perfnotices_lab_print_info() {
	echo '<div class="notice notice-info"><p>' . esc_html( get_option( 'perfnotices_lab_info_text', 'Fixture info notice' ) ) . '</p></div>';
}
