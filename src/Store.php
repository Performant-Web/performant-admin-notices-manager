<?php
/**
 * Held and dismissed notices, per user.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

use Throwable;

/**
 * SPEC §9 component 7. Notices are collected in memory during the request and merged once, after the
 * last notice hook; the options are written only when their content changed (§10).
 *
 * Besides the notices, the held option keeps a small `archive` of the newest dismissed ones, so Restore
 * has the markup back (the dismissed list itself is only hash and time).
 */
final class Store {

	public const HELD      = 'perfnotices_held';
	public const DISMISSED = 'perfnotices_dismissed';

	private const MAX_HELD      = 50;
	private const MAX_DISMISSED = 200;
	private const MAX_ARCHIVE   = 20;
	private const MAX_SEEN      = 100;
	private const MAX_AGE       = 90 * DAY_IN_SECONDS;
	private const MAX_BYTES     = 10240;

	/**
	 * Notices captured in this request, by hash.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $pending = array();

	/**
	 * Callbacks taken off this request: "kind:slug|hook".
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $seen = array();

	/**
	 * Whether to use the global user options; null detects it from the admin screen.
	 *
	 * @var bool|null
	 */
	private ?bool $global;

	/**
	 * The DismissHandler runs on admin-post.php, which has no network or user admin context, so it says which form to use.
	 *
	 * @param bool|null $force_global True for the global lists, false for this site's, null to detect.
	 */
	public function __construct( ?bool $force_global = null ) {
		$this->global = $force_global;
	}

	/**
	 * Hook the store: the last notice hook merges what was captured.
	 */
	public function register(): void {
		add_action( 'all_admin_notices', array( $this, 'flush' ), PHP_INT_MAX, 0 );
	}

	/**
	 * Collector for the HookWatcher.
	 *
	 * @param array<string, mixed> $notice A parsed notice plus 'hook' and 'source'.
	 */
	public function collect( array $notice ): void {
		$label = ( $notice['source']['kind'] ?? '' ) . ':' . ( $notice['source']['slug'] ?? '' );

		$this->pending[ $notice['hash'] ] = $notice;

		$this->seen[ $label . '|' . $notice['hook'] ] = array(
			'source' => $label,
			'key'    => $label,
			'hook'   => $notice['hook'],
		);
	}

	/**
	 * Merge what was captured and write. If anything fails, the new notices are printed (SPEC §6.5).
	 */
	public function flush(): void {
		$user_id = get_current_user_id();
		try {
			$this->merge( $user_id );
		} catch ( Throwable $e ) {
			$this->log( $e );
			$this->print_notices( $this->unheld( $user_id ) );
		}
	}

	/**
	 * Held notices, oldest first.
	 *
	 * @param int $user_id User.
	 * @return array<string, array<string, mixed>>
	 */
	public function held( int $user_id ): array {
		$notices = $this->load_held( $user_id )['notices'];
		uasort( $notices, array( $this, 'by_age' ) );
		return $notices;
	}

	/**
	 * Number of held notices.
	 *
	 * @param int $user_id User.
	 */
	public function count( int $user_id ): int {
		return count( $this->load_held( $user_id )['notices'] );
	}

	/**
	 * How many were dismissed by the cap.
	 *
	 * @param int $user_id User.
	 */
	public function dropped( int $user_id ): int {
		return $this->load_held( $user_id )['dropped'];
	}

	/**
	 * Dismissed hashes, newest first.
	 *
	 * @param int $user_id User.
	 * @return array<string, int> Hash => time.
	 */
	public function dismissed( int $user_id ): array {
		$list = $this->load_dismissed( $user_id );
		arsort( $list );
		return $list;
	}

	/**
	 * Recently dismissed notices that can still be restored, newest dismissal first.
	 *
	 * @param int $user_id User.
	 * @return array<int, array<string, mixed>> Held-entry shape plus `dismissed_at`.
	 */
	public function archived( int $user_id ): array {
		$archive   = $this->load_held( $user_id )['archive'];
		$dismissed = $this->load_dismissed( $user_id );
		$out       = array();
		foreach ( $archive as $hash => $entry ) {
			if ( isset( $dismissed[ $hash ] ) ) {
				$entry['dismissed_at'] = $dismissed[ $hash ];
				$out[]                 = $entry;
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return array( $b['dismissed_at'], $a['id'] ) <=> array( $a['dismissed_at'], $b['id'] );
			}
		);
		return array_slice( $out, 0, self::MAX_ARCHIVE );
	}

	/**
	 * Dismiss a held notice by id.
	 *
	 * @param int    $user_id User.
	 * @param string $id      Notice id.
	 */
	public function dismiss( int $user_id, string $id ): bool {
		$held = $this->load_held( $user_id );
		if ( ! isset( $held['notices'][ $id ] ) ) {
			return false;
		}
		$entry = $held['notices'][ $id ];
		unset( $held['notices'][ $id ] );
		$dismissed = $this->load_dismissed( $user_id );

		$dismissed[ $entry['hash'] ]       = time();
		$held['archive'][ $entry['hash'] ] = $entry;
		return $this->save( $user_id, $held, $dismissed );
	}

	/**
	 * Put a dismissed notice back into the held list, subject to the cap.
	 *
	 * @param int    $user_id User.
	 * @param string $hash    Notice hash.
	 */
	public function restore( int $user_id, string $hash ): bool {
		$held      = $this->load_held( $user_id );
		$dismissed = $this->load_dismissed( $user_id );
		if ( ! isset( $dismissed[ $hash ], $held['archive'][ $hash ] ) ) {
			return false;
		}
		$entry               = $held['archive'][ $hash ];
		$entry['first_seen'] = time();
		unset( $dismissed[ $hash ], $held['archive'][ $hash ] );
		$held['notices'][ $entry['id'] ] = $entry;
		return $this->save( $user_id, $held, $dismissed );
	}

	/**
	 * Merge captured notices into the lists and write them if they changed.
	 *
	 * @param int $user_id User.
	 */
	private function merge( int $user_id ): void {
		$held      = $this->load_held( $user_id );
		$dismissed = $this->load_dismissed( $user_id );
		$fresh     = array();
		foreach ( $this->pending as $hash => $notice ) {
			$id = substr( $hash, 0, 12 );
			if ( isset( $dismissed[ $hash ] ) || isset( $held['notices'][ $id ] ) ) {
				continue;
			}
			$entry                  = $this->entry( $notice );
			$held['notices'][ $id ] = $entry;
			$fresh[ $id ]           = $entry;
		}
		if ( ! $this->save( $user_id, $held, $dismissed ) ) {
			$this->print_notices( $fresh );
		}
	}

	/**
	 * Apply the cap and pruning, write what changed. False when a write failed.
	 *
	 * @param int                  $user_id   User.
	 * @param array<string, mixed> $held      Held data.
	 * @param array<string, int>   $dismissed Dismissed list.
	 */
	private function save( int $user_id, array $held, array $dismissed ): bool {
		$excess = count( $held['notices'] ) - self::MAX_HELD;
		uasort( $held['notices'], array( $this, 'by_age' ) );
		for ( $i = 0; $i < $excess; $i++ ) {
			$oldest = reset( $held['notices'] );
			unset( $held['notices'][ $oldest['id'] ] );
			$dismissed[ $oldest['hash'] ]       = time();
			$held['archive'][ $oldest['hash'] ] = $oldest;
			++$held['dropped'];
		}
		$dismissed       = $this->prune( $dismissed );
		$held['archive'] = array_slice( array_intersect_key( $held['archive'], $dismissed ), -self::MAX_ARCHIVE, null, true );

		$stored       = $this->load_held( $user_id );
		$held_changed = $held !== $stored;
		if ( $held_changed || $dismissed !== $this->load_dismissed( $user_id ) ) {
			// `seen` rides along on a write the request makes anyway (SPEC §10: no write for it alone).
			$held['seen'] = $this->seen ? $this->seen_now() : $held['seen'];
			$held_changed = $held !== $stored;
		}
		$held_ok      = ! $held_changed || $this->write( $user_id, self::HELD, $held );
		$dismissed_ok = $dismissed === $this->load_dismissed( $user_id ) || $this->write( $user_id, self::DISMISSED, $dismissed );
		return $held_ok && $dismissed_ok;
	}

	/**
	 * Drop dismissed entries older than 90 days, then the oldest beyond 200.
	 *
	 * @param array<string, int> $dismissed Hash => time.
	 * @return array<string, int>
	 */
	private function prune( array $dismissed ): array {
		$dismissed = array_filter(
			$dismissed,
			static function ( $time ) {
				return $time >= time() - self::MAX_AGE;
			}
		);
		asort( $dismissed );
		return array_slice( $dismissed, -self::MAX_DISMISSED, null, true );
	}

	/**
	 * The stored form of a captured notice.
	 *
	 * @param array<string, mixed> $notice Parsed notice.
	 * @return array<string, mixed>
	 */
	private function entry( array $notice ): array {
		$markup = (string) $notice['markup'];
		$cut    = strlen( $markup ) > self::MAX_BYTES;
		return array(
			'id'         => substr( $notice['hash'], 0, 12 ),
			'hash'       => $notice['hash'],
			'source'     => array(
				'kind' => $notice['source']['kind'] ?? '',
				'slug' => $notice['source']['slug'] ?? '',
			),
			'type'       => $notice['type'],
			'markup'     => $cut ? $this->truncate( $markup ) : $markup,
			'url'        => $this->request_url(),
			'first_seen' => time(),
			'truncated'  => $cut,
		);
	}

	/**
	 * Cut markup to the byte limit on a character boundary, with its tags closed.
	 *
	 * @param string $markup Markup.
	 */
	private function truncate( string $markup ): string {
		$length   = self::MAX_BYTES;
		$balanced = '';
		for ( $try = 0; $try < 20 && $length > 0; $try++ ) {
			$cut = substr( $markup, 0, $length );
			while ( '' !== $cut && ! preg_match( '//u', $cut ) ) {
				$cut = substr( $cut, 0, -1 );
			}
			$balanced = force_balance_tags( $cut );
			$over     = strlen( $balanced ) - self::MAX_BYTES;
			if ( $over <= 0 ) {
				return $balanced;
			}
			$length = strlen( $cut ) - $over;
		}
		return '';
	}

	/**
	 * This admin request, relative to the admin URL, without nonce or the show-all switch.
	 */
	private function request_url(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only parsed, then escaped on output.
		$uri  = remove_query_arg( array( '_wpnonce', 'perfnotices_show_all' ), (string) $uri );
		$base = (string) wp_parse_url( is_network_admin() ? network_admin_url() : admin_url(), PHP_URL_PATH );
		return 0 === strpos( $uri, $base ) ? substr( $uri, strlen( $base ) ) : ltrim( $uri, '/' );
	}

	/**
	 * Notices captured in this request that are not in the held list (after a failure).
	 *
	 * @param int $user_id User.
	 * @return array<string, mixed>[]
	 */
	private function unheld( int $user_id ): array {
		try {
			$held = $this->load_held( $user_id )['notices'];
		} catch ( Throwable $e ) {
			$held = array();
		}
		$out = array();
		foreach ( $this->pending as $hash => $notice ) {
			if ( ! isset( $held[ substr( $hash, 0, 12 ) ] ) ) {
				$out[] = $notice;
			}
		}
		return $out;
	}

	/**
	 * Echo notices with the markup they printed.
	 *
	 * @param array<int|string, array<string, mixed>> $notices Notices.
	 */
	private function print_notices( array $notices ): void {
		foreach ( $notices as $notice ) {
			echo $notice['markup']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed as the other plugin printed it.
		}
	}

	/**
	 * Callbacks taken off on the last request that changed the lists, for diagnostics.
	 *
	 * @param int $user_id User.
	 * @return array<int, array<string, string>> Each has `source`, `hook` and (since v0.2) `key`; older entries have no `key`.
	 */
	public function seen( int $user_id ): array {
		return $this->load_held( $user_id )['seen'];
	}

	/**
	 * This request's callbacks: sorted, unique, at most 100.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function seen_now(): array {
		$seen = array_values( $this->seen );
		usort(
			$seen,
			static function ( $a, $b ) {
				return strcmp( $a['source'] . '|' . $a['hook'], $b['source'] . '|' . $b['hook'] );
			}
		);
		return array_slice( $seen, 0, self::MAX_SEEN );
	}

	/**
	 * Held data, normalised.
	 *
	 * @param int $user_id User.
	 * @return array{notices: array<string, array<string, mixed>>, dropped: int, archive: array<string, array<string, mixed>>, seen: array<int, array<string, string>>}
	 */
	private function load_held( int $user_id ): array {
		$raw = $this->read( $user_id, self::HELD );
		return array(
			'notices' => is_array( $raw['notices'] ?? null ) ? $raw['notices'] : array(),
			'dropped' => (int) ( $raw['dropped'] ?? 0 ),
			'archive' => is_array( $raw['archive'] ?? null ) ? $raw['archive'] : array(),
			'seen'    => is_array( $raw['seen'] ?? null ) ? $raw['seen'] : array(),
		);
	}

	/**
	 * Dismissed list, normalised.
	 *
	 * @param int $user_id User.
	 * @return array<string, int>
	 */
	private function load_dismissed( int $user_id ): array {
		$raw = $this->read( $user_id, self::DISMISSED );
		return is_array( $raw ) ? array_map( 'intval', $raw ) : array();
	}

	/**
	 * Read this site's copy (network admin and user admin: the global one).
	 *
	 * @param int    $user_id User.
	 * @param string $key     Option name.
	 * @return mixed
	 */
	private function read( int $user_id, string $key ) {
		return get_user_meta( $user_id, $this->meta_key( $key ), true );
	}

	/**
	 * Write the user option, per site or global.
	 *
	 * @param int    $user_id User.
	 * @param string $key     Option name.
	 * @param mixed  $value   Value.
	 */
	private function write( int $user_id, string $key, $value ): bool {
		return false !== update_user_option( $user_id, $key, $value, $this->is_global() );
	}

	/**
	 * Meta key of an option: the site prefix is added unless global.
	 *
	 * @param string $key Option name.
	 */
	private function meta_key( string $key ): string {
		global $wpdb;
		return $this->is_global() ? $key : $wpdb->get_blog_prefix() . $key;
	}

	/**
	 * Network admin and user admin belong to no site.
	 */
	private function is_global(): bool {
		return $this->global ?? ( is_network_admin() || is_user_admin() );
	}

	/**
	 * Order by first seen, then id.
	 *
	 * @param array<string, mixed> $a One.
	 * @param array<string, mixed> $b Other.
	 */
	private function by_age( array $a, array $b ): int {
		return array( $a['first_seen'], $a['id'] ) <=> array( $b['first_seen'], $b['id'] );
	}

	/**
	 * Log only when WP_DEBUG_LOG is on.
	 *
	 * @param Throwable $e The error.
	 */
	private function log( Throwable $e ): void {
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'Admin Notices Manager: the notice store failed, notices are printing normally: ' . get_class( $e ) . ': ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug log only.
		}
	}
}
