<?php
/**
 * Placement: where our screen lives in the admin menu (SPEC §9 component 20, F12).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * Reads the three placement choices from Settings (network and user admin always get the defaults) and keeps old links working.
 */
final class Placement {

	/**
	 * Hook the redirect for links that point at the other parent. Core stops such a request with a 404 before admin_init, and fires this action first.
	 */
	public function register(): void {
		add_action( 'wp_admin_page_not_found', array( $this, 'redirect_old_links' ) );
	}

	/**
	 * The parent menu file: `index.php` or `tools.php`.
	 */
	public static function parent(): string {
		return (string) Settings::v02()['menu_parent'];
	}

	/**
	 * Whether the parent's top-level item shows the bubble too.
	 */
	public static function bubble_on_parent(): bool {
		return (bool) Settings::v02()['bubble_parent'];
	}

	/**
	 * The list order: `source` or `newest`.
	 */
	public static function order(): string {
		return (string) Settings::v02()['order'];
	}

	/**
	 * WordPress refuses `?page=perfnotices` under the wrong parent. Send a GET for it to the current parent, keeping every other argument.
	 */
	public function redirect_old_links(): void {
		global $pagenow;
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$page   = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compares the page name.
		if ( 'GET' !== $method || Panel::SLUG !== $page || ! in_array( $pagenow, array( 'index.php', 'tools.php' ), true ) ) {
			return;
		}
		$parent = self::parent();
		if ( $pagenow === $parent ) {
			return;
		}
		$args = array();
		foreach ( wp_unslash( $_GET ) as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passed on through add_query_arg(), which escapes nothing; wp_safe_redirect() sanitises the URL.
			$args[ (string) $key ] = $value;
		}
		wp_safe_redirect( add_query_arg( $args, self_admin_url( $parent ) ), 302 );
		exit;
	}
}
