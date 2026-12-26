<?php
/**
 * Decides what stays where it is.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * SPEC §9 component 4: two pure decisions, no hooking (§6.2, 6.6, 6.7, show-all).
 */
final class KeepInPlaceRules {

	/**
	 * Query parameters that mean "this page is the result of an action" (SPEC §6.7, §15 Q1).
	 * Each core entry names the core file that reads it for a result notice (WordPress 7.2).
	 * `saved` stays because the SPEC names it; no wp-admin screen reads it.
	 */
	public const RESULT_PARAMS = array(
		'settings-updated', // wp-admin/includes/template.php:1908.
		'updated',          // wp-admin/options-head.php:18.
		'message',          // wp-admin/edit-form-advanced.php:215.
		'saved',            // SPEC §6.7 only.
		'deleted',          // wp-admin/plugins.php:716.
		'trashed',          // wp-admin/edit.php:352.
		'untrashed',        // wp-admin/edit.php:353.
		'activate',         // wp-admin/plugins.php:743.
		'deactivate',       // wp-admin/plugins.php:747.
		'update',           // wp-admin/users.php:654.
		'activated',        // wp-admin/themes.php:280.
		'activate-multi',   // wp-admin/plugins.php:745.
		'deactivate-multi', // wp-admin/plugins.php:749.
		'locked',           // wp-admin/edit.php:350.
		'attached',         // wp-admin/upload.php:24.
		'detach',           // wp-admin/upload.php:41.
	);

	/**
	 * Whether a callback stays on its hook and runs normally.
	 *
	 * @param mixed  $callback Any callable shape.
	 * @param string $hook     The hook it is on.
	 */
	public static function keeps_callback( $callback, string $hook ): bool {
		if ( ShowAll::is_on() ) {
			return true;
		}
		$kind = SourceResolver::resolve( $callback );
		if ( 'core' === $kind['kind'] ) {
			return true;
		}
		if ( 'plugin' === $kind['kind'] && 'performant-admin-notices-manager' === $kind['slug'] ) {
			return true;
		}
		if ( SourceRules::keeps( $kind ) ) {
			return true;
		}
		return true === apply_filters( 'perfnotices_keep_in_place', false, $callback, $hook );
	}

	/**
	 * Whether a parsed notice is printed where it was.
	 *
	 * @param array<string, mixed> $notice A NoticeParser entry.
	 */
	public static function keeps_notice( array $notice ): bool {
		$type = $notice['type'] ?? '';
		if ( 'error' === $type ) {
			return true === Settings::get()['keep_errors'];
		}
		return 'success' === $type && self::is_action_result();
	}

	/**
	 * Whether this request is the result of the user's own action.
	 */
	public static function is_action_result(): bool {
		// Read-only: only the names of the parameters are looked at, never their values.
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			return true;
		}
		foreach ( self::RESULT_PARAMS as $param ) {
			if ( isset( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, values ignored.
				return true;
			}
		}
		return false;
	}
}
