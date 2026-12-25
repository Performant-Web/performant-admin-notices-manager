<?php
/**
 * Plugin Name: Fixture notice administrators only
 * Description: Test-only fixture: prints only for users who can manage options (never shipped).
 * Version: 1.0.0
 *
 * @package PerformantNoticeLab
 */

add_action( 'admin_notices', 'perfnotices_lab_print_admins_only' );

/** Print the notice for administrators. */
function perfnotices_lab_print_admins_only() {
	if ( current_user_can( 'manage_options' ) ) {
		echo '<div class="notice notice-info"><p>Fixture administrators-only notice</p></div>';
	}
}
