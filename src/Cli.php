<?php
/**
 * The `wp admin-notices` command.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

use WP_CLI;

/**
 * SPEC §9 component 15. Registered only when WP-CLI runs, so no other request pays for it.
 *
 * Manage the notices held for a user.
 */
final class Cli {

	private const TEXT_LENGTH = 80;

	/**
	 * Lists the notices held for the user.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - ids
	 *   - count
	 * ---
	 *
	 * [--network]
	 * : Use the user's global list (network admin).
	 *
	 * ## EXAMPLES
	 *
	 *     wp admin-notices list --user=admin
	 *     wp admin-notices list --user=admin --format=json
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Flags.
	 */
	public function list( $args, $assoc ): void {
		unset( $args );
		$rows   = $this->rows( $this->store( $assoc ), $this->user() );
		$format = (string) ( $assoc['format'] ?? 'table' );
		if ( ! $rows && 'table' === $format ) {
			WP_CLI::log( 'Nothing is held.' );
			return;
		}
		WP_CLI\Utils\format_items( $format, $rows, array( 'id', 'source', 'type', 'first_seen', 'text' ) );
	}

	/**
	 * Dismisses held notices by id.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more ids from `wp admin-notices list`.
	 *
	 * [--network]
	 * : Use the user's global list (network admin).
	 *
	 * ## EXAMPLES
	 *
	 *     wp admin-notices dismiss 0123456789ab --user=admin
	 *
	 * @param array<int, string>   $args  Ids.
	 * @param array<string, mixed> $assoc Flags.
	 */
	public function dismiss( $args, $assoc ): void {
		$error = $this->dismiss_ids( $this->store( $assoc ), $this->user(), $args );
		if ( null !== $error ) {
			WP_CLI::error( $error );
		}
		WP_CLI::success( 'Dismissed ' . count( self::unique_ids( $args ) ) . ' notice(s).' );
	}

	/**
	 * Dismisses every id, or none: all ids are checked first, and a repeated id counts once.
	 *
	 * @param Store              $store   Store.
	 * @param int                $user_id User.
	 * @param array<int, string> $ids     Ids.
	 * @return string|null Null on success, otherwise the error message.
	 */
	public function dismiss_ids( Store $store, int $user_id, array $ids ): ?string {
		$ids     = self::unique_ids( $ids );
		$missing = $this->unknown_id( $store, $user_id, $ids );
		if ( null !== $missing ) {
			return 'No held notice with id ' . $missing . '.';
		}
		foreach ( $ids as $id ) {
			if ( ! $store->dismiss( $user_id, $id ) ) {
				return 'Could not dismiss ' . $id . '.';
			}
		}
		return null;
	}

	/**
	 * The ids as strings, each once, in the order given.
	 *
	 * @param array<int|string, mixed> $ids Ids.
	 * @return array<int, string>
	 */
	private static function unique_ids( array $ids ): array {
		return array_values( array_unique( array_map( 'strval', $ids ) ) );
	}

	/**
	 * Turns "show everything" on or off for this site.
	 *
	 * ## OPTIONS
	 *
	 * <state>
	 * : on or off.
	 * ---
	 * options:
	 *   - on
	 *   - off
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp admin-notices show-all on
	 *
	 * @subcommand show-all
	 *
	 * @param array<int, string>   $args  State.
	 * @param array<string, mixed> $assoc Flags.
	 */
	public function show_all( $args, $assoc ): void {
		unset( $assoc );
		$on = 'on' === ( $args[0] ?? '' );
		if ( ! $on && 'off' !== ( $args[0] ?? '' ) ) {
			WP_CLI::error( 'Use on or off.' );
		}
		self::set_show_all( $on );
		WP_CLI::success( 'Show everything is ' . ( $on ? 'on' : 'off' ) . '.' );
	}

	/**
	 * Lists the keep-rules, or sets one.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, or set.
	 * ---
	 * options:
	 *   - list
	 *   - set
	 * ---
	 *
	 * [<source>]
	 * : For set: plugin:<slug> or theme:<slug>, as `rule list` prints it.
	 *
	 * [<value>]
	 * : For set: keep (stays where it is) or collect.
	 *
	 * [--format=<format>]
	 * : For list: table, json or csv.
	 *
	 * ## EXAMPLES
	 *
	 *     wp admin-notices rule list
	 *     wp admin-notices rule set plugin:akismet keep
	 *
	 * @param array<int, string>   $args  Action, source, value.
	 * @param array<string, mixed> $assoc Flags.
	 */
	public function rule( $args, $assoc ): void {
		if ( 'list' === ( $args[0] ?? '' ) ) {
			$rows   = ( new CliSettings() )->rule_rows();
			$format = (string) ( $assoc['format'] ?? 'table' );
			if ( ! $rows && 'table' === $format ) {
				WP_CLI::log( 'No rules: every plugin and theme is collected.' );
				return;
			}
			WP_CLI\Utils\format_items( $format, $rows, array( 'source', 'label', 'rule' ) );
			return;
		}
		if ( 'set' !== ( $args[0] ?? '' ) ) {
			WP_CLI::error( 'Use rule list or rule set <source> <keep|collect>.' );
		}
		$source = (string) ( $args[1] ?? '' );
		$writer = new CliSettings();
		$error  = $writer->set_rule( $source, (string) ( $args[2] ?? '' ) );
		if ( null !== $error ) {
			WP_CLI::error( $error );
		}
		$kept = $writer->has_rule( $source );
		WP_CLI::success( $writer->source_label( $source ) . ' is now ' . ( $kept ? 'kept where it is' : 'collected' ) . '.' );
	}

	/**
	 * Sets which roles get a collected view: those given, plus administrator.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : set.
	 * ---
	 * options:
	 *   - set
	 * ---
	 *
	 * <roles>
	 * : Comma-separated role slugs.
	 *
	 * ## EXAMPLES
	 *
	 *     wp admin-notices roles set editor,author
	 *
	 * @param array<int, string>   $args  Action, roles.
	 * @param array<string, mixed> $assoc Flags.
	 */
	public function roles( $args, $assoc ): void {
		unset( $assoc );
		$error = ( new CliSettings() )->set_roles( (string) ( $args[1] ?? '' ) );
		if ( null !== $error ) {
			WP_CLI::error( $error );
		}
		WP_CLI::success( 'Roles: ' . implode( ', ', (array) Settings::v02()['capture_roles'] ) . '.' );
	}

	/**
	 * Rows for the list: held order, five columns.
	 *
	 * @param Store $store   Store.
	 * @param int   $user_id User.
	 * @return array<int, array<string, string>>
	 */
	public function rows( Store $store, int $user_id ): array {
		$rows = array();
		foreach ( $store->held( $user_id ) as $notice ) {
			$text   = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $notice['markup'] ) ) );
			$rows[] = array(
				'id'         => (string) $notice['id'],
				'source'     => SourceResolver::label( (array) $notice['source'] ),
				'type'       => (string) $notice['type'],
				'first_seen' => gmdate( 'Y-m-d H:i:s', (int) $notice['first_seen'] ),
				'text'       => mb_substr( $text, 0, self::TEXT_LENGTH ),
			);
		}
		return $rows;
	}

	/**
	 * The first id that is not held, or null when all are.
	 *
	 * @param Store              $store   Store.
	 * @param int                $user_id User.
	 * @param array<int, string> $ids     Ids.
	 */
	public function unknown_id( Store $store, int $user_id, array $ids ): ?string {
		$held = $store->held( $user_id );
		foreach ( $ids as $id ) {
			if ( ! isset( $held[ $id ] ) ) {
				return (string) $id;
			}
		}
		return null;
	}

	/**
	 * Set show_all, keeping the other keys; a broken option becomes the defaults.
	 *
	 * @param bool $on New value.
	 */
	public static function set_show_all( bool $on ): void {
		$settings             = Settings::get();
		$settings['show_all'] = $on;
		update_option( Settings::OPTION, $settings );
	}

	/**
	 * The store for this site, or the global lists with --network.
	 *
	 * @param array<string, mixed> $assoc Flags.
	 */
	private function store( array $assoc ): Store {
		return new Store( ! empty( $assoc['network'] ) );
	}

	/**
	 * The current user, or an error.
	 */
	private function user(): int {
		$id = get_current_user_id();
		if ( $id < 1 ) {
			WP_CLI::error( 'Pass --user=<id|login|email>.' );
		}
		return $id;
	}
}
