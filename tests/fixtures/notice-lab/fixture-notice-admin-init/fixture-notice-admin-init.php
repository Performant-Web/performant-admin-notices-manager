<?php
/**
 * Plugin Name: Fixture notice admin_init
 * Description: Test-only fixture: echoes a notice on admin_init, outside the four notice hooks (never shipped).
 * Version: 1.0.0
 *
 * @package PerformantNoticeLab
 */

add_action( 'admin_init', 'perfnotices_lab_echo_admin_init' );

/** Echo the fixture notice early. */
function perfnotices_lab_echo_admin_init() {
	echo '<div class="notice notice-info"><p>Fixture admin_init echo</p></div>';
}
