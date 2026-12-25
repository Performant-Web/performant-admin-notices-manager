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
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		self::$lifecycle = new Lifecycle();
		self::$lifecycle->register();

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfnotices_loaded' );
	}
}
