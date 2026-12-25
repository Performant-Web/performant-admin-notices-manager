<?php
/**
 * Plugin Name: Fixture notice network
 * Description: Test-only fixture: prints a notice on network_admin_notices (never shipped).
 * Version: 1.0.0
 * Network: true
 *
 * @package PerformantNoticeLab
 */

add_action( 'network_admin_notices', 'perfnotices_lab_print_network' );

/** Print the network fixture notice. */
function perfnotices_lab_print_network() {
	echo '<div class="notice notice-info"><p>Fixture network notice</p></div>';
}
