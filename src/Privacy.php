<?php
/**
 * Personal-data exporter and eraser, and the privacy-policy suggestion.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * SPEC §9 component 17, §13 (CORE C13). Held notices can contain whatever a plugin printed, so they go
 * into core's personal-data export and are removed by its eraser, on every site and in the global form.
 * Dismissed lists hold only hashes and times: erased, not exported.
 */
final class Privacy {

	private const GROUP = 'perfnotices';

	/**
	 * Hook the exporter and eraser. Core runs them through admin-ajax.php, so this is hooked there too.
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param mixed $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public function add_exporter( $exporters ): array {
		$exporters                = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::GROUP ] = array(
			'exporter_friendly_name' => __( 'Admin notices held for you', 'performant-admin-notices-manager' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param mixed $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public function add_eraser( $erasers ): array {
		$erasers                = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::GROUP ] = array(
			'eraser_friendly_name' => __( 'Admin notices held for you', 'performant-admin-notices-manager' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Suggest a paragraph for the privacy policy (admin_init only, as core requires).
	 */
	public static function add_policy_text(): void {
		$text = __( 'This site uses Performant Admin Notices Manager. When a plugin shows an admin notice to a logged-in user, a copy is kept in that user\'s account so they can read it later on Dashboard → Notices. Notices can contain whatever the plugin printed. Nothing is sent outside this site.', 'performant-admin-notices-manager' );
		wp_add_privacy_policy_content( 'Performant Admin Notices Manager', wpautop( esc_html( $text ) ) );
	}

	/**
	 * Export one held list per page: page n is the n-th held key of the user, in key order.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export( $email, $page = 1 ): array {
		$user = get_user_by( 'email', (string) $email );
		$page = max( 1, (int) $page );
		$keys = array();
		$data = array();
		if ( $user ) {
			$keys = $this->keys( $user->ID, Store::HELD );
			$key  = $keys[ $page - 1 ] ?? null;
			$data = null === $key ? array() : $this->items( $key, get_user_meta( $user->ID, $key, true ) );
		}
		return array(
			'data' => $data,
			'done' => $page >= count( $keys ),
		);
	}

	/**
	 * Delete every held and dismissed list of the user, on every site and the global one.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( $email ): array {
		$user    = get_user_by( 'email', (string) $email );
		$user_id = $user ? $user->ID : 0;
		$removed = false;
		if ( $user_id > 0 ) {
			$keys = array_merge( $this->keys( $user_id, Store::HELD ), $this->keys( $user_id, Store::DISMISSED ) );
			foreach ( $keys as $key ) {
				$removed = delete_user_meta( $user_id, $key ) || $removed;
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * The user's meta keys that end in a list name, sorted: `{prefix}perfnotices_held` per site, plus the global key.
	 *
	 * @param int    $user_id User.
	 * @param string $name    Store::HELD or Store::DISMISSED.
	 * @return string[]
	 */
	private function keys( int $user_id, string $name ): array {
		$all  = get_user_meta( $user_id );
		$keys = array();
		foreach ( array_keys( is_array( $all ) ? $all : array() ) as $key ) {
			if ( substr( (string) $key, -strlen( $name ) ) === $name ) {
				$keys[] = (string) $key;
			}
		}
		sort( $keys );
		return $keys;
	}

	/**
	 * Export items for one held list: its held notices and its archive of recently dismissed ones.
	 *
	 * @param string $key  Meta key.
	 * @param mixed  $held Stored held data.
	 * @return array<int, array<string, mixed>>
	 */
	private function items( string $key, $held ): array {
		$lists = array(
			'notices' => __( 'Held', 'performant-admin-notices-manager' ),
			'archive' => __( 'Recently dismissed', 'performant-admin-notices-manager' ),
		);
		$items = array();
		foreach ( $lists as $list => $status ) {
			$entries = is_array( $held ) && is_array( $held[ $list ] ?? null ) ? $held[ $list ] : array();
			foreach ( $entries as $index => $entry ) {
				if ( is_array( $entry ) ) {
					$items[] = array(
						'group_id'    => self::GROUP,
						'group_label' => __( 'Admin notices', 'performant-admin-notices-manager' ),
						'item_id'     => self::GROUP . '-' . $key . '-' . $list . '-' . $index,
						'data'        => $this->fields( $entry, $status ),
					);
				}
			}
		}
		return $items;
	}

	/**
	 * Name/value pairs for one stored notice.
	 *
	 * @param array<string, mixed> $entry  Stored notice.
	 * @param string               $status "Held" or "Recently dismissed".
	 * @return array<int, array{name: string, value: string}>
	 */
	private function fields( array $entry, string $status ): array {
		$source = is_array( $entry['source'] ?? null ) ? $entry['source'] : array();
		$seen   = (int) ( $entry['first_seen'] ?? 0 );
		$values = array(
			__( 'Source', 'performant-admin-notices-manager' )     => SourceResolver::label( $source ),
			__( 'Type', 'performant-admin-notices-manager' )       => (string) ( $entry['type'] ?? '' ),
			__( 'First seen', 'performant-admin-notices-manager' ) => $seen > 0 ? (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $seen ) : '',
			__( 'Status', 'performant-admin-notices-manager' )     => $status,
			__( 'Screen', 'performant-admin-notices-manager' )     => (string) ( $entry['url'] ?? '' ),
			__( 'Text', 'performant-admin-notices-manager' )       => $this->text( (string) ( $entry['markup'] ?? '' ) ),
		);
		$fields = array();
		foreach ( $values as $name => $value ) {
			$fields[] = array(
				'name'  => (string) $name,
				'value' => $value,
			);
		}
		return $fields;
	}

	/**
	 * The text of captured markup, tags stripped and whitespace collapsed.
	 *
	 * @param string $markup Markup.
	 */
	private function text( string $markup ): string {
		$text = html_entity_decode( wp_strip_all_tags( $markup ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
