<?php
/**
 * The Copy diagnostics block.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * SPEC §9 component 14 (CORE C8): plain text for a support request. Nothing personal, nothing sent anywhere.
 */
final class Diagnostics {

	private const SITE_HEALTH_KEY = 'performant-admin-notices-manager';

	/**
	 * Plugin folders of other notice managers (SPEC §4).
	 */
	private const OTHER_MANAGERS = array(
		'disable-admin-notices',
		'admin-site-enhancements',
		'admin-notices-manager',
		'wp-admin-notification-center',
		'unnotifier',
	);

	/**
	 * Hook the Site Health section and the script for our own screen.
	 */
	public function register(): void {
		add_filter( 'debug_information', array( $this, 'site_health' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Core's clipboard script, on our screen only.
	 *
	 * @param string $hook_suffix Admin page hook suffix.
	 */
	public function enqueue( $hook_suffix ): void {
		if ( 0 === strpos( (string) $hook_suffix, 'dashboard_page_' . Panel::SLUG ) && current_user_can( 'manage_options' ) ) {
			wp_enqueue_script( 'clipboard' );
		}
	}

	/**
	 * The whole block, one `Label: value` per line.
	 */
	public function text(): string {
		$lines = array();
		foreach ( $this->facts() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Add the section to Site Health → Info.
	 *
	 * @param mixed $info Sections so far.
	 * @return mixed
	 */
	public function site_health( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$fields = array();
		foreach ( $this->facts() as $label => $value ) {
			$fields[ sanitize_key( $label ) ] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		$info[ self::SITE_HEALTH_KEY ] = array(
			'label'  => __( 'Performant Admin Notices Manager', 'performant-admin-notices-manager' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * The screen section: heading, detected problem, text box, Copy button. Empty for users who cannot manage options.
	 */
	public function section(): string {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$out = '<h2>' . esc_html__( 'Copy diagnostics', 'performant-admin-notices-manager' ) . '</h2>';
		foreach ( $this->other_managers() as $name ) {
			$out .= '<p>' . esc_html(
				sprintf(
					/* translators: %s: plugin name. */
					__( '%s also manages admin notices. Notices it removes never reach this plugin, and ours never reach it. Keep one of them active.', 'performant-admin-notices-manager' ),
					$name
				)
			) . ' <a href="https://performantweb.com/guides">' . esc_html__( 'Learn more', 'performant-admin-notices-manager' ) . '</a></p>';
		}
		$out .= '<p>' . esc_html__( 'Paste this into a support request. It contains no personal data.', 'performant-admin-notices-manager' ) . '</p>';
		$out .= '<textarea id="perfnotices-diagnostics" class="large-text code" rows="12" readonly>' . esc_textarea( $this->text() ) . '</textarea>';
		$out .= '<p><button type="button" class="button" data-clipboard-target="#perfnotices-diagnostics">' . esc_html__( 'Copy diagnostics', 'performant-admin-notices-manager' ) . '</button> '
			. '<span id="perfnotices-copied" aria-live="polite"></span></p>';
		return $out . $this->script();
	}

	/**
	 * Inline script: wire the button, say "Copied.". Nothing runs without it; the textarea still works.
	 */
	private function script(): string {
		$done = wp_json_encode( __( 'Copied.', 'performant-admin-notices-manager' ), JSON_HEX_TAG | JSON_HEX_AMP );
		return '<script>(function(){var b=document.querySelector("[data-clipboard-target=\\"#perfnotices-diagnostics\\"]");'
			. 'if(!b||typeof ClipboardJS==="undefined"){return;}'
			. 'var c=new ClipboardJS(b);c.on("success",function(){document.getElementById("perfnotices-copied").textContent=' . $done . ';});})();</script>';
	}

	/**
	 * Label → value, in the order of the block.
	 *
	 * @return array<string, string>
	 */
	private function facts(): array {
		global $wpdb;
		$store    = new Store();
		$user_id  = get_current_user_id();
		$home     = (array) wp_parse_url( home_url() );
		$settings = Settings::get();
		$yes_no   = static function ( $on ): string {
			return $on ? 'yes' : 'no';
		};
		$server   = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown';
		$theme    = wp_get_theme();
		$reason   = ShowAll::reason();

		return array(
			'Plugin'                                 => 'Performant Admin Notices Manager ' . PERFNOTICES_VERSION,
			'WordPress'                              => get_bloginfo( 'version' ),
			'PHP'                                    => PHP_VERSION,
			'Database server'                        => (string) $wpdb->db_server_info(),
			'Web server'                             => $server,
			'Multisite'                              => $yes_no( is_multisite() ),
			'Site'                                   => ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ),
			'Settings'                               => Settings::is_valid()
				? 'show_all=' . $yes_no( $settings['show_all'] ) . ', keep_errors=' . $yes_no( $settings['keep_errors'] ) . ', keep_data=' . $yes_no( $settings['keep_data'] )
				: 'settings unreadable',
			'Source rules'                           => $this->source_rules_text(),
			'Roles collected'                        => $this->roles_text(),
			'Placement'                              => $this->placement_text(),
			'Show everything'                        => $reason ?? 'off',
			'Held notices'                           => (string) $store->count( $user_id ),
			'Dropped notices'                        => (string) $store->dropped( $user_id ),
			'Theme'                                  => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'Active plugins'                         => implode( '; ', $this->active_plugins() ),
			'Other notice managers active'           => $this->other_managers() ? implode( '; ', $this->other_managers() ) : 'none',
			'Callbacks taken off on the last change' => $this->seen( $store, $user_id ),
		);
	}

	/**
	 * "none", or "N kept in place: plugin:a, theme:b" with the keys sorted.
	 */
	private function source_rules_text(): string {
		$keys = array_keys( Settings::v02()['source_rules'] );
		if ( ! $keys ) {
			return 'none';
		}
		sort( $keys );
		return count( $keys ) . ' kept in place: ' . implode( ', ', $keys );
	}

	/**
	 * The role slugs whose notices are collected, sorted.
	 */
	private function roles_text(): string {
		$roles = array_values( (array) Settings::v02()['capture_roles'] );
		sort( $roles );
		return implode( ', ', $roles );
	}

	/**
	 * The three placement choices as they are used after validation.
	 */
	private function placement_text(): string {
		return 'menu_parent=' . Placement::parent()
			. ', bubble_parent=' . ( Placement::bubble_on_parent() ? 'yes' : 'no' )
			. ', order=' . Placement::order();
	}

	/**
	 * `kind:slug on hook` entries, or "none".
	 *
	 * @param Store $store   Store.
	 * @param int   $user_id User.
	 */
	private function seen( Store $store, int $user_id ): string {
		$items = array();
		foreach ( $store->seen( $user_id ) as $entry ) {
			$items[] = ( $entry['source'] ?? '' ) . ' on ' . ( $entry['hook'] ?? '' );
		}
		return $items ? implode( '; ', $items ) : 'none';
	}

	/**
	 * Plugin files that are active here or network-wide.
	 *
	 * @return array<int, string>
	 */
	private function active_files(): array {
		$files = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$files = array_merge( $files, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return array_values( array_unique( array_filter( array_map( 'strval', $files ) ) ) );
	}

	/**
	 * "Name version", sorted by name.
	 *
	 * @return array<int, string>
	 */
	private function active_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all   = get_plugins();
		$names = array();
		foreach ( $this->active_files() as $file ) {
			$names[] = isset( $all[ $file ] )
				? trim( $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'] )
				: dirname( $file );
		}
		natcasesort( $names );
		return array_values( $names );
	}

	/**
	 * Names of other notice managers that are active.
	 *
	 * @return array<int, string>
	 */
	private function other_managers(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all   = get_plugins();
		$found = array();
		foreach ( $this->active_files() as $file ) {
			$folder = dirname( $file );
			if ( in_array( $folder, self::OTHER_MANAGERS, true ) ) {
				$found[] = $all[ $file ]['Name'] ?? $folder;
			}
		}
		return $found;
	}
}
