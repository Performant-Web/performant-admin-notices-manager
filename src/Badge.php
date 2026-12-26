<?php
/**
 * Badge: the count bubble on our Notices item and, if chosen, on its parent item (SPEC §9 component 10, F2).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * Adds the bubble while the menu is built, then corrects it in the footer when a notice arrived later in the same request.
 */
final class Badge {

	/**
	 * Class on the bubble, so the footer script can find and replace it.
	 */
	private const CLASS_NAME = 'perfnotices-bubble';

	/**
	 * The count printed into the menu on this request.
	 *
	 * @var int
	 */
	private int $printed = 0;

	/**
	 * Held notices.
	 *
	 * @var Store
	 */
	private Store $store;

	/**
	 * Use the given store, or a new one for the held list.
	 *
	 * @param Store|null $store Store.
	 */
	public function __construct( ?Store $store = null ) {
		$this->store = $store ?? new Store();
	}

	/**
	 * Hook the menu on the three admin menus, and the footer for the same-request correction.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_bubble' ), PHP_INT_MAX );
		add_action( 'network_admin_menu', array( $this, 'add_bubble' ), PHP_INT_MAX );
		add_action( 'user_admin_menu', array( $this, 'add_bubble' ), PHP_INT_MAX );
		add_action( 'admin_footer', array( $this, 'footer' ) );
	}

	/**
	 * Put the bubble on our submenu item and on the Dashboard item. Nothing is added when nothing is held.
	 */
	public function add_bubble(): void {
		$this->printed = $this->count();
		$markup        = self::markup( $this->printed );
		if ( '' === $markup ) {
			return;
		}

		global $menu, $submenu;
		$parent = Placement::parent();
		foreach ( (array) ( $submenu[ $parent ] ?? array() ) as $index => $item ) {
			if ( Panel::SLUG === ( $item[2] ?? '' ) ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- core prints its menu from these globals; the bubble has to live in them.
				$submenu[ $parent ][ $index ][0] .= $markup;
			}
		}
		if ( ! Placement::bubble_on_parent() ) {
			return;
		}
		foreach ( (array) $menu as $index => $item ) {
			if ( ( $item[2] ?? '' ) === $parent ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- as above, the Dashboard item's title is read from this global.
				$menu[ $index ][0] .= $markup;
			}
		}
	}

	/**
	 * When the count changed after the menu was printed, replace both bubbles with one inline script. Nothing is printed when it did not change.
	 */
	public function footer(): void {
		$now = $this->count();
		if ( $now === $this->printed ) {
			return;
		}
		$this->printed = $now;
		wp_print_inline_script_tag( self::update_script( self::markup( $now ) ) );
	}

	/**
	 * The bubble markup for a count, or an empty string for zero.
	 *
	 * @param int $count Held notices.
	 */
	private static function markup( int $count ): string {
		if ( $count < 1 ) {
			return '';
		}
		$label = sprintf(
			/* translators: %s: number of held notices. */
			_n( '%s held notice', '%s held notices', $count, 'performant-admin-notices-manager' ),
			number_format_i18n( $count )
		);
		return ' <span class="awaiting-mod count-' . $count . ' ' . self::CLASS_NAME . '">'
			. '<span class="pending-count" aria-hidden="true">' . number_format_i18n( $count ) . '</span>'
			. '<span class="screen-reader-text">' . esc_html( $label ) . '</span></span>';
	}

	/**
	 * Script that removes the bubbles from the menu and adds the given markup to the Dashboard item and our submenu item.
	 *
	 * @param string $markup Bubble markup, possibly empty.
	 */
	private static function update_script( string $markup ): string {
		$html = wp_json_encode( $markup, JSON_HEX_TAG | JSON_HEX_AMP );
		$top  = Placement::bubble_on_parent() ? ( 'tools.php' === Placement::parent() ? 'menu-tools' : 'menu-dashboard' ) : '';
		return '(function(){'
			. 'var html=' . $html . ';'
			. 'var top=' . wp_json_encode( $top ) . ';'
			. 'document.querySelectorAll("#adminmenu .' . self::CLASS_NAME . '").forEach(function(el){el.remove();});'
			. 'if(!html){return;}'
			. 'var targets=[document.querySelector("#adminmenu a[href*=\"page=' . Panel::SLUG . '\"]")];'
			. 'if(top){targets.push(document.querySelector("#" + top + " .wp-menu-name"));}'
			. 'targets.forEach(function(el){if(el){el.insertAdjacentHTML("beforeend",html);}});'
			. '})();';
	}

	/**
	 * Number of held notices for the signed-in user (their own, never another user's).
	 */
	private function count(): int {
		return $this->store->count( get_current_user_id() );
	}
}
