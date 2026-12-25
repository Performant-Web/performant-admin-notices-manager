<?php
/**
 * Takes other plugins' callbacks off the notice hooks, for this request.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

use Closure;
use SplObjectStorage;
use Throwable;
use WP_Hook;

/**
 * SPEC §9 component 2. Each callback is replaced in its own slot (same priority, same id, same order)
 * by a wrapper that runs it through the Capturer. Only the in-memory hook list changes (§6.8).
 */
final class HookWatcher {

	public const HOOKS = array( 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' );

	/**
	 * Runs the callbacks.
	 *
	 * @var Capturer
	 */
	private Capturer $capturer;

	/**
	 * Wrappers made here, so they are not wrapped twice.
	 *
	 * @var SplObjectStorage<Closure, bool>
	 */
	private SplObjectStorage $wrappers;

	/**
	 * Constructor.
	 *
	 * @param callable $collect Receives each captured notice.
	 */
	public function __construct( callable $collect ) {
		$this->capturer = new Capturer( $collect );
		$this->wrappers = new SplObjectStorage();
	}

	/**
	 * Watch the four hooks, before any other callback on them.
	 */
	public function register(): void {
		foreach ( self::HOOKS as $hook ) {
			add_action(
				$hook,
				function () use ( $hook ): void {
					$this->take_over( $hook );
				},
				PHP_INT_MIN,
				0
			);
		}
	}

	/**
	 * Wrap every callback on a hook that is not kept in place (nothing, when show-all is on).
	 *
	 * @param string $hook Hook name.
	 */
	private function take_over( string $hook ): void {
		try {
			if ( ShowAll::is_on() ) {
				return;
			}
			$this->wrap_hook( $hook );
		} catch ( Throwable $e ) {
			unset( $e ); // Fail open: whatever is not wrapped yet runs normally.
		}
	}

	/**
	 * Wrap the callbacks on a hook that are not wrapped yet.
	 *
	 * @param string $hook Hook name.
	 */
	private function wrap_hook( string $hook ): void {
		global $wp_filter;
		if ( ! isset( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof WP_Hook ) {
			return;
		}
		$hook_object = $wp_filter[ $hook ];
		$list        = $hook_object->callbacks;
		foreach ( $list as $priority => $items ) {
			foreach ( $items as $id => $item ) {
				$original = $item['function'];
				if ( ( $original instanceof Closure && $this->wrappers->contains( $original ) ) || $this->keeps( $original, $hook ) ) {
					continue;
				}
				// Replacing only the function keeps the slot, id and order.
				$hook_object->callbacks[ $priority ][ $id ]['function'] = $this->wrapper( $original, $hook ); // @phpstan-ignore assign.propertyType
			}
		}
	}

	/**
	 * Whether a callback stays as it is. If the rules fail, it does.
	 *
	 * @param mixed  $callback The callback.
	 * @param string $hook     Hook name.
	 */
	private function keeps( $callback, string $hook ): bool {
		try {
			return KeepInPlaceRules::keeps_callback( $callback, $hook );
		} catch ( Throwable $e ) {
			return true;
		}
	}

	/**
	 * A closure that runs the original through the Capturer, then wraps callbacks added meanwhile.
	 *
	 * @param mixed  $original The callback.
	 * @param string $hook     Hook name.
	 */
	private function wrapper( $original, string $hook ): Closure {
		$wrapper = function ( ...$args ) use ( $original, $hook ): void {
			$this->capturer->run( $original, array_values( $args ), $hook );
			$this->take_over( $hook ); // A callback may have added another one at a later priority.
		};
		$this->wrappers->attach( $wrapper );
		return $wrapper;
	}
}
