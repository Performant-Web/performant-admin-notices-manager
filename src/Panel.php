<?php
/**
 * The Notices screen: held notices grouped by source.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

use WP_HTML_Tag_Processor;

/**
 * SPEC §9 component 9 (part 1: the held list). Server-rendered with WordPress markup only: no CSS or JS of ours.
 */
final class Panel {

	public const SLUG = 'perfnotices';

	/**
	 * Hook the menu entry on the three admin menus (single site, network admin, user admin).
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'network_admin_menu', array( $this, 'add_page' ) );
		add_action( 'user_admin_menu', array( $this, 'add_page' ) );
	}

	/**
	 * Notices under Dashboard or Tools (Placement). No top-level menu and no admin-bar item (SPEC §6.1).
	 */
	public function add_page(): void {
		add_submenu_page(
			Placement::parent(),
			__( 'Notices', 'performant-admin-notices-manager' ),
			__( 'Notices', 'performant-admin-notices-manager' ),
			'read',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Print the screen for the current user.
	 */
	public function render(): void {
		$store   = new Store();
		$user_id = get_current_user_id();
		$notices = $store->held( $user_id );
		$dropped = $store->dropped( $user_id );

		echo '<div class="wrap"><h1>' . esc_html__( 'Notices', 'performant-admin-notices-manager' ) . '</h1><hr class="wp-header-end">';
		settings_errors();
		$this->done_line();
		$this->paused_box();
		if ( ! $notices ) {
			echo '<p>' . esc_html__( 'Nothing is held.', 'performant-admin-notices-manager' ) . '</p>';
		} else {
			$this->count_line( count( $notices ) );
		}
		if ( $dropped > 0 ) {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: %d: number of notices dismissed by the cap. */
					_n(
						'%d older notice was dismissed to keep this list at 50. You can restore the recent ones below.',
						'%d older notices were dismissed to keep this list at 50. You can restore the recent ones below.',
						$dropped,
						'performant-admin-notices-manager'
					),
					$dropped
				)
			) . '</p>';
		}
		if ( 'newest' === Placement::order() ) {
			foreach ( $this->newest_first( $notices ) as $notice ) {
				$this->notice( $notice, true );
			}
		} else {
			foreach ( $this->groups( $notices ) as $group ) {
				$this->group( $group );
			}
		}
		$this->recently_dismissed( $store->archived( $user_id ) );
		$this->limits();
		echo ( new Diagnostics() )->section(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside Diagnostics.
		Settings::render_form();
		SettingsForm::render();
		echo '</div>';
	}

	/**
	 * "Recently dismissed": each entry with Restore (the handler is a separate component).
	 *
	 * @param array<int, array<string, mixed>> $entries Archived notices.
	 */
	private function recently_dismissed( array $entries ): void {
		echo '<h2>' . esc_html__( 'Recently dismissed', 'performant-admin-notices-manager' ) . '</h2>';
		if ( ! $entries ) {
			echo '<p>' . esc_html__( 'Nothing was dismissed recently.', 'performant-admin-notices-manager' ) . '</p>';
			return;
		}
		foreach ( $entries as $entry ) {
			$clean = Sanitiser::clean( (string) $entry['markup'] );
			echo '<div class="perfnotices-dismissed">';
			echo '<p><strong>' . esc_html( SourceResolver::label( (array) $entry['source'] ) ) . '</strong></p>';
			echo $this->keep_in_place( $clean['html'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitiser::clean() output.
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: date and time. */
					__( 'Dismissed %s', 'performant-admin-notices-manager' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['dismissed_at'] )
				)
			) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="perfnotices_restore">';
			echo '<input type="hidden" name="hash" value="' . esc_attr( (string) $entry['hash'] ) . '">';
			$this->scope_field();
			wp_nonce_field( 'perfnotices_restore' );
			submit_button( __( 'Restore', 'performant-admin-notices-manager' ), 'secondary small', '', false );
			echo '</form></div>';
		}
	}

	/**
	 * "What we cannot catch": always shown, in plain words (the readme says the same).
	 */
	private function limits(): void {
		echo '<h2>' . esc_html__( 'What we cannot catch', 'performant-admin-notices-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'Some notices still show on their own screen, because they are not printed where this plugin can collect them:', 'performant-admin-notices-manager' ) . '</p><ul class="ul-disc">';
		$items = array(
			__( 'Notices printed outside the four notice hooks (for example during admin_init, in admin_head or in the footer).', 'performant-admin-notices-manager' ),
			__( 'Notices added by JavaScript after the page loads.', 'performant-admin-notices-manager' ),
			__( "Notices in the block editor's own notice area.", 'performant-admin-notices-manager' ),
			__( "WordPress's own update, security and Site Health notices, error notices (unless you change the setting), and the message after your own action stay where they are on purpose.", 'performant-admin-notices-manager' ),
		);
		foreach ( $items as $item ) {
			echo '<li>' . esc_html( $item ) . '</li>';
		}
		echo '</ul><p>' . esc_html__( 'To see every notice where it was printed, add ?perfnotices_show_all=1 to the address of any admin screen.', 'performant-admin-notices-manager' ) . '</p>';
	}

	/**
	 * "N notices are held."
	 *
	 * @param int $count Number held.
	 */
	private function count_line( int $count ): void {
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %d: number of held notices. */
				_n( '%d notice is held.', '%d notices are held.', $count, 'performant-admin-notices-manager' ),
				$count
			)
		) . '</p>';
	}

	/**
	 * Tell the handler which lists these are: admin-post.php has no network or user admin context.
	 */
	private function scope_field(): void {
		$scope = is_network_admin() || is_user_admin() ? 'global' : 'site';
		echo '<input type="hidden" name="scope" value="' . esc_attr( $scope ) . '">';
	}

	/**
	 * The one line after Dismiss or Restore, on our own screen only.
	 */
	private function done_line(): void {
		$done  = isset( $_GET['perfnotices_done'] ) ? sanitize_key( wp_unslash( $_GET['perfnotices_done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a message.
		$lines = array(
			'dismissed' => __( 'Notice dismissed.', 'performant-admin-notices-manager' ),
			'restored'  => __( 'Notice restored.', 'performant-admin-notices-manager' ),
			'missing'   => __( 'That notice is no longer in your list.', 'performant-admin-notices-manager' ),
		);
		if ( isset( $lines[ $done ] ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html( $lines[ $done ] ) . '</p></div>';
		}
	}

	/**
	 * The paused state, on our own screen only (SPEC §6.12).
	 */
	private function paused_box(): void {
		$reason = ShowAll::reason();
		if ( null === $reason ) {
			return;
		}
		$causes = array(
			'setting'         => __( 'Show everything is on in the settings below', 'performant-admin-notices-manager' ),
			'constant'        => __( 'the PERFORMANT_NOTICES_SHOW_ALL constant is set', 'performant-admin-notices-manager' ),
			'query'           => __( 'this page was opened with perfnotices_show_all=1', 'performant-admin-notices-manager' ),
			'settings_broken' => __( "the plugin's settings could not be read", 'performant-admin-notices-manager' ),
		);
		$cause  = $causes[ $reason ] ?? $reason;
		echo '<div class="notice notice-warning inline"><p>' . esc_html(
			sprintf(
				/* translators: %s: why capture is paused. */
				__( 'Capture is paused: %s; notices are printing normally.', 'performant-admin-notices-manager' ),
				$cause
			)
		) . '</p></div>';
	}

	/**
	 * One list, newest first seen on top; ties by id so the order is stable.
	 *
	 * @param array<string, array<string, mixed>> $notices Held notices.
	 * @return array<int, array<string, mixed>>
	 */
	private function newest_first( array $notices ): array {
		$list = array_values( $notices );
		usort(
			$list,
			static function ( $a, $b ) {
				return array( (int) $b['first_seen'], (string) $a['id'] ) <=> array( (int) $a['first_seen'], (string) $b['id'] );
			}
		);
		return $list;
	}

	/**
	 * Group notices by source, oldest group first.
	 *
	 * @param array<string, array<string, mixed>> $notices Held notices, oldest first.
	 * @return array<int, array{label: string, notices: array<int, array<string, mixed>>}>
	 */
	private function groups( array $notices ): array {
		$groups = array();
		foreach ( $notices as $notice ) {
			$source = (array) ( $notice['source'] ?? array() );
			$key    = ( $source['kind'] ?? '' ) . ':' . ( $source['slug'] ?? '' );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'label'   => SourceResolver::label( $source ),
					'oldest'  => (int) $notice['first_seen'],
					'notices' => array(),
				);
			}
			$groups[ $key ]['notices'][] = $notice;
		}
		$groups = array_values( $groups );
		usort(
			$groups,
			static function ( $a, $b ) {
				return array( $a['oldest'], $a['label'] ) <=> array( $b['oldest'], $b['label'] );
			}
		);
		return $groups;
	}

	/**
	 * One source: heading with its count, then its notices.
	 *
	 * @param array{label: string, notices: array<int, array<string, mixed>>} $group Group.
	 */
	private function group( array $group ): void {
		echo '<h2>' . esc_html( sprintf( '%s (%d)', $group['label'], count( $group['notices'] ) ) ) . '</h2>';
		foreach ( $group['notices'] as $notice ) {
			$this->notice( $notice );
		}
	}

	/**
	 * One notice: sanitised markup, details, Dismiss.
	 *
	 * @param array<string, mixed> $notice     Held notice.
	 * @param bool                 $with_source Print the source label above the markup (the list has no group headings).
	 */
	private function notice( array $notice, bool $with_source = false ): void {
		$clean = Sanitiser::clean( (string) $notice['markup'] );
		$id    = (string) $notice['id'];

		echo '<div class="perfnotices-notice" id="' . esc_attr( 'perfnotices-' . $id ) . '">';
		if ( $with_source ) {
			echo '<p><strong>' . esc_html( SourceResolver::label( (array) ( $notice['source'] ?? array() ) ) ) . '</strong></p>';
		}
		echo $this->keep_in_place( $clean['html'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitiser::clean() output.
		echo '<p class="description">' . esc_html( $this->details( $notice ) );
		if ( $clean['removed'] ) {
			echo ' ' . esc_html__( 'Some parts of this notice (scripts or forms) are not shown here.', 'performant-admin-notices-manager' );
			echo ' <a href="' . esc_url( $this->origin_url( (string) $notice['url'] ) ) . '">' . esc_html__( 'Open where it came from', 'performant-admin-notices-manager' ) . '</a>';
		}
		echo '</p>';
		$this->dismiss_form( $id );
		echo '</div>';
	}

	/**
	 * "Warning. First seen …. (shortened)"
	 *
	 * @param array<string, mixed> $notice Held notice.
	 */
	private function details( array $notice ): string {
		$types = array(
			'error'   => __( 'Error', 'performant-admin-notices-manager' ),
			'warning' => __( 'Warning', 'performant-admin-notices-manager' ),
			'success' => __( 'Success', 'performant-admin-notices-manager' ),
			'info'    => __( 'Info', 'performant-admin-notices-manager' ),
		);
		$type  = $types[ $notice['type'] ?? '' ] ?? __( 'No type', 'performant-admin-notices-manager' );
		$when  = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $notice['first_seen'] );
		/* translators: 1: notice type, 2: date and time. */
		$line = sprintf( __( '%1$s. First seen %2$s.', 'performant-admin-notices-manager' ), $type, $when );
		if ( ! empty( $notice['truncated'] ) ) {
			$line .= ' ' . __( '(shortened)', 'performant-admin-notices-manager' );
		}
		return $line;
	}

	/**
	 * The page the notice came from, in the admin we are in.
	 *
	 * @param string $url Path relative to the admin URL.
	 */
	private function origin_url( string $url ): string {
		if ( is_network_admin() ) {
			return network_admin_url( $url );
		}
		return is_user_admin() ? user_admin_url( $url ) : admin_url( $url );
	}

	/**
	 * Core's common.js moves div.notice, .updated and .error to the page top unless they are `inline`; keep ours in their group.
	 *
	 * @param string $html Sanitised markup.
	 */
	private function keep_in_place( string $html ): string {
		$tags = new WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag() && ( $tags->has_class( 'notice' ) || $tags->has_class( 'updated' ) || $tags->has_class( 'error' ) ) ) {
			$tags->add_class( 'inline' );
			return $tags->get_updated_html();
		}
		return $html;
	}

	/**
	 * A plain form so Dismiss works without JavaScript (the handler is a separate component).
	 *
	 * @param string $id Notice id.
	 */
	private function dismiss_form( string $id ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="perfnotices_dismiss">';
		echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
		$this->scope_field();
		wp_nonce_field( 'perfnotices_dismiss' );
		submit_button( __( 'Dismiss', 'performant-admin-notices-manager' ), 'secondary small', '', false );
		echo '</form>';
	}
}
