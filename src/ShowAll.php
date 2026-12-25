<?php
/**
 * The ways to switch capture off.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * SPEC §9 component 13, §6.12: evaluated first, always available.
 */
final class ShowAll {

	/**
	 * Cached result: false = not computed yet.
	 *
	 * @var string|null|false
	 */
	private static $cache = false;

	/**
	 * Why capture is off for this request, or null when it runs.
	 */
	public static function reason(): ?string {
		if ( false === self::$cache ) {
			self::$cache = self::compute();
		}
		return self::$cache;
	}

	/**
	 * Whether capture is off.
	 */
	public static function is_on(): bool {
		return null !== self::reason();
	}

	/**
	 * Forget the cached result (tests).
	 */
	public static function reset(): void {
		self::$cache = false;
	}

	/**
	 * Evaluate the causes in order.
	 */
	private static function compute(): ?string {
		if ( defined( 'PERFORMANT_NOTICES_SHOW_ALL' ) && true === PERFORMANT_NOTICES_SHOW_ALL ) {
			return 'constant';
		}
		// Read-only switch that changes nothing stored, so no nonce.
		if ( isset( $_GET['perfnotices_show_all'] ) && '1' === $_GET['perfnotices_show_all'] && current_user_can( 'read' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display switch.
			return 'query';
		}
		if ( ! Settings::is_valid() ) {
			return 'settings_broken';
		}
		if ( Settings::get()['show_all'] ) {
			return 'setting';
		}
		return null;
	}
}
