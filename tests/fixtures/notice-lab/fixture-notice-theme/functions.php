<?php
/**
 * Test-only fixture theme functions (never shipped).
 *
 * @package PerformantNoticeLab
 */

add_action( 'admin_notices', 'perfnotices_lab_print_theme' );

/** Print the theme fixture notice. */
function perfnotices_lab_print_theme() {
	echo '<div class="notice notice-info"><p>Fixture theme notice</p></div>';
}
