<?php
/**
 * Dismiss and Restore through admin-post.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * SPEC §9 component 11. Works only on the current user's own lists (SPEC §13): no user field is read.
 */
final class DismissHandler {

	/**
	 * Hook the two actions. Logged-in only: there is no nopriv handler.
	 */
	public function register(): void {
		add_action( 'admin_post_perfnotices_dismiss', array( $this, 'dismiss' ) );
		add_action( 'admin_post_perfnotices_restore', array( $this, 'restore' ) );
	}

	/**
	 * Dismiss a held notice.
	 */
	public function dismiss(): void {
		check_admin_referer( 'perfnotices_dismiss' );
		$this->authorise();
		$id = $this->field( 'id', '/^[a-f0-9]{12}$/' );
		$ok = '' !== $id && $this->store()->dismiss( get_current_user_id(), $id );
		$this->done( $ok ? 'dismissed' : 'missing' );
	}

	/**
	 * Restore a dismissed notice.
	 */
	public function restore(): void {
		check_admin_referer( 'perfnotices_restore' );
		$this->authorise();
		$hash = $this->field( 'hash', '/^[a-f0-9]{64}$/' );
		$ok   = '' !== $hash && $this->store()->restore( get_current_user_id(), $hash );
		$this->done( $ok ? 'restored' : 'missing' );
	}

	/**
	 * Any signed-in user who can read may manage their own list.
	 */
	private function authorise(): void {
		if ( ! current_user_can( 'read' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'performant-admin-notices-manager' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * The store for the lists the form came from.
	 */
	private function store(): Store {
		$scope = $this->field( 'scope', '/^(site|global)$/' );
		return new Store( 'global' === $scope );
	}

	/**
	 * A posted value, or an empty string when it is missing or malformed.
	 *
	 * @param string $name    Field name.
	 * @param string $pattern Allowed form.
	 */
	private function field( string $name, string $pattern ): string {
		$value = isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_key( wp_unslash( $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by check_admin_referer() before this runs.
		return preg_match( $pattern, $value ) ? $value : '';
	}

	/**
	 * Go back to where the user was, with the outcome.
	 *
	 * @param string $result dismissed, restored or missing.
	 */
	private function done( string $result ): void {
		$back = wp_get_referer();
		$back = $back ? $back : admin_url( 'index.php?page=' . Panel::SLUG );
		wp_safe_redirect( add_query_arg( 'perfnotices_done', $result, $back ) );
		exit;
	}
}
