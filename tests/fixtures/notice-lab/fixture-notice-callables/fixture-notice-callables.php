<?php
/**
 * Plugin Name: Fixture notice callables
 * Description: Test-only fixture: closure, static, object, throwing and success notices (never shipped).
 * Version: 1.0.0
 *
 * @package PerformantNoticeLab
 */

/** Holds the static and object callbacks. */
class Perfnotices_Lab_Callables {

	/** Static method callback. */
	public static function print_static() {
		echo '<div class="notice notice-info"><p>Fixture static method notice</p></div>';
	}

	/** Object method callback. */
	public function print_object() {
		echo '<div class="notice notice-info"><p>Fixture object method notice</p></div>';
	}
}

add_action(
	'admin_notices',
	function () {
		echo '<div class="notice notice-info"><p>Fixture closure notice</p></div>';
	}
);
add_action( 'admin_notices', array( 'Perfnotices_Lab_Callables', 'print_static' ) );
add_action( 'admin_notices', array( new Perfnotices_Lab_Callables(), 'print_object' ) );
add_action( 'admin_notices', 'perfnotices_lab_print_saved' );
// Last, so everything else has printed before it throws.
add_action( 'admin_notices', 'perfnotices_lab_print_throwing', 99 );

/** The result of the user's own action. */
function perfnotices_lab_print_saved() {
	echo '<div class="notice notice-success"><p>Fixture saved notice</p></div>';
}

/** Prints, then throws (fail-open case). */
function perfnotices_lab_print_throwing() {
	echo '<div class="notice notice-info"><p>Fixture throwing notice</p></div>';
	throw new RuntimeException( 'Fixture throwing notice' );
}
