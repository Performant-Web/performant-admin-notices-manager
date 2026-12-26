<?php
/**
 * Schema version, versioned migrations and the registry of stored data.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

use Throwable;

/**
 * SPEC §14 and §9 component 16 (CORE C12).
 */
final class Lifecycle {

	public const VERSION_OPTION = 'perfnotices_version';
	public const SCHEMA_VERSION = 4;

	/**
	 * Version => idempotent callable, ascending.
	 *
	 * @var array<int, callable>
	 */
	private array $steps;

	/**
	 * Create the lifecycle.
	 *
	 * @param array<int, callable>|null $steps Override the steps (tests).
	 */
	public function __construct( ?array $steps = null ) {
		$this->steps = $steps ?? array(
			1 => array( $this, 'step_record_version' ),
			2 => array( $this, 'step_default_settings' ),
			3 => array( $this, 'step_autoload_options' ),
			4 => array( $this, 'step_v02_keys' ),
		);
	}

	/**
	 * Hook the migration to admin screens only.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_migrate' ) );
	}

	/**
	 * Run pending steps when the stored version is behind the code.
	 */
	public function maybe_migrate(): void {
		$stored = (int) get_option( self::VERSION_OPTION, 0 );
		$steps  = $this->steps;
		ksort( $steps );

		foreach ( $steps as $version => $step ) {
			if ( $version <= $stored ) {
				continue;
			}
			try {
				call_user_func( $step );
			} catch ( Throwable $e ) {
				if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
					error_log( sprintf( 'perfnotices: migration %d failed: %s', $version, $e->getMessage() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only when WP_DEBUG_LOG is on.
				}
				return;
			}
			update_option( self::VERSION_OPTION, $version, true );
		}
	}

	/**
	 * Activation callback: migrate silently.
	 */
	public function activate(): void {
		$this->maybe_migrate();
	}

	/**
	 * Everything the plugin stores (SPEC §9 Data).
	 *
	 * @return array<string, string[]>
	 */
	public static function registry(): array {
		return array(
			'options'      => array( 'perfnotices_settings', self::VERSION_OPTION ),
			'user_options' => array( 'perfnotices_held', 'perfnotices_dismissed' ),
		);
	}

	/**
	 * Delete everything in the registry on every site whose "Keep data on uninstall" is off (SPEC §14).
	 * The global lists (network and user admin) follow the main site's setting. Failures are not caught:
	 * whatever is left is for the leftover scan to find.
	 */
	public static function uninstall(): void {
		$registry = self::registry();
		$sites    = is_multisite() ? get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) : array( get_current_blog_id() );

		foreach ( $sites as $site ) {
			if ( ! self::keeps_data( (int) $site ) ) {
				self::on_site( (int) $site, static fn() => self::delete_site_data( $registry ) );
			}
		}

		if ( ! self::keeps_data( get_main_site_id() ) ) {
			foreach ( $registry['user_options'] as $key ) {
				delete_metadata( 'user', 0, $key, '', true );
			}
		}
	}

	/**
	 * Whether a site's raw settings hold keep_data === true.
	 *
	 * @param int $site Site ID.
	 */
	private static function keeps_data( int $site ): bool {
		$settings = self::on_site( $site, static fn() => get_option( Settings::OPTION ) );
		return is_array( $settings ) && true === ( $settings['keep_data'] ?? null );
	}

	/**
	 * Run a callback on a site; switching exists on multisite only.
	 *
	 * @param int      $site     Site ID.
	 * @param callable $callback Work to do there.
	 * @return mixed What the callback returns.
	 */
	private static function on_site( int $site, callable $callback ) {
		if ( ! is_multisite() ) {
			return $callback();
		}
		switch_to_blog( $site );
		try {
			return $callback();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Delete the current site's options, transients and every user's prefixed user options.
	 *
	 * @param array<string, string[]> $registry The registry.
	 */
	private static function delete_site_data( array $registry ): void {
		global $wpdb;
		foreach ( $registry['options'] as $option ) {
			delete_option( $option );
		}
		foreach ( $registry['transients'] ?? array() as $transient ) {
			delete_transient( $transient );
		}
		foreach ( $registry['user_options'] as $key ) {
			delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . $key, '', true );
		}
	}

	/**
	 * Step 1: only records the version (the loop saves it).
	 */
	public function step_record_version(): void {}

	/**
	 * Step 4: the v0.2 keys live inside the settings option and read as defaults when missing; nothing to migrate.
	 */
	public function step_v02_keys(): void {}

	/**
	 * Step 2: write the default settings only when the option does not exist, so a later deletion is not silently repaired (SPEC F5).
	 */
	public function step_default_settings(): void {
		add_option( Settings::OPTION, Settings::defaults(), '', true );
	}

	/**
	 * Step 3: both options are read on every admin page, so they load with the other autoloaded options (SPEC §5).
	 */
	public function step_autoload_options(): void {
		wp_set_option_autoload_values(
			array(
				Settings::OPTION     => true,
				self::VERSION_OPTION => true,
			)
		);
	}
}
