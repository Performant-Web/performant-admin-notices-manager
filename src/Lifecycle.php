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
	public const SCHEMA_VERSION = 2;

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
			update_option( self::VERSION_OPTION, $version, false );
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
			'transients'   => array( 'perfnotices_seen' ),
		);
	}

	/**
	 * Step 1: only records the version (the loop saves it).
	 */
	public function step_record_version(): void {}

	/**
	 * Step 2: write the default settings only when the option does not exist, so a later deletion is not silently repaired (SPEC F5).
	 */
	public function step_default_settings(): void {
		add_option( Settings::OPTION, Settings::defaults(), '', false );
	}
}
