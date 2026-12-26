<?php
/**
 * Plugin entry point.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * The lifecycle component.
	 *
	 * @var Lifecycle|null
	 */
	private static ?Lifecycle $lifecycle = null;

	/**
	 * Activation hook callback.
	 */
	public static function activate(): void {
		( self::$lifecycle ?? new Lifecycle() )->activate();
	}

	/**
	 * Hook everything up, once. Outside the admin nothing is hooked, so front-end, REST and cron requests pay nothing; AJAX gets only the privacy exporter and eraser (SPEC §6.10, §13).
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		if ( is_admin() ) {
			// Core runs exporters and erasers through admin-ajax.php: the one thing hooked on AJAX (SPEC §13).
			( new Privacy() )->register();
		}

		if ( self::is_admin_request() ) {
			self::$lifecycle = new Lifecycle();
			self::$lifecycle->register();
			add_action( 'admin_init', array( Settings::class, 'register' ) );
			( new Panel() )->register();
			( new Badge() )->register();
			( new Placement() )->register();
			( new DismissHandler() )->register();
			( new SettingsForm() )->register();
			( new Diagnostics() )->register();
			add_action( 'admin_init', array( Privacy::class, 'add_policy_text' ) );
			add_action( 'admin_init', array( self::class, 'start_capture' ), 0 );
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'admin-notices', Cli::class );
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfnotices_loaded' );
	}

	/**
	 * Turn capture on for the signed-in user. Without a user there is nowhere to keep notices, so nothing is captured.
	 */
	public static function start_capture(): void {
		$user_id = get_current_user_id();
		// Unticked role: nothing is registered, so the user's notices print where they were (SPEC F11).
		if ( $user_id < 1 || ! RoleRules::collects_for( $user_id ) ) {
			return;
		}
		$store = new Store();
		$store->register();
		( new HookWatcher( array( $store, 'collect' ) ) )->register();
	}

	/**
	 * Whether this is a wp-admin page. AJAX calls to admin-ajax.php also pass is_admin(), but they show no screen, so they are excluded.
	 */
	private static function is_admin_request(): bool {
		return is_admin() && ! wp_doing_ajax();
	}
}
