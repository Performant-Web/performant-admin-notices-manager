<?php
/**
 * The plugin's settings option.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * SPEC §9 component 12 (C2): schema, defaults, sanitising, validity.
 */
final class Settings {

	public const OPTION = 'perfnotices_settings';

	/**
	 * Default values.
	 *
	 * @return array<string, bool>
	 */
	public static function defaults(): array {
		return array(
			'show_all'    => false,
			'keep_errors' => true,
			'keep_data'   => false,
		);
	}

	/**
	 * Register the option (no REST, SPEC §9).
	 */
	public static function register(): void {
		register_setting(
			'perfnotices',
			self::OPTION,
			array(
				'type'              => 'object',
				'show_in_rest'      => false,
				'default'           => self::defaults(),
				'sanitize_callback' => array( self::class, 'sanitize' ),
			)
		);
		self::register_fields();
	}

	/**
	 * Labels of the three checkboxes (exact wording per the issue).
	 *
	 * @return array<string, string>
	 */
	private static function labels(): array {
		return array(
			'show_all'    => __( 'Show everything: print every notice where it was and collect nothing', 'performant-admin-notices-manager' ),
			'keep_errors' => __( 'Keep error notices where they are', 'performant-admin-notices-manager' ),
			'keep_data'   => __( 'Keep data on uninstall: held and dismissed notices and these settings stay when the plugin is deleted', 'performant-admin-notices-manager' ),
		);
	}

	/**
	 * The Settings API section and its three fields.
	 */
	private static function register_fields(): void {
		add_settings_section( 'perfnotices_main', __( 'Settings', 'performant-admin-notices-manager' ), '__return_null', 'perfnotices' );
		foreach ( self::labels() as $key => $label ) {
			add_settings_field(
				'perfnotices_' . $key,
				'',
				array( self::class, 'render_field' ),
				'perfnotices',
				'perfnotices_main',
				array(
					'key'   => $key,
					'label' => $label,
				)
			);
		}
	}

	/**
	 * One checkbox.
	 *
	 * @param array<string, string> $args Field key and label.
	 */
	public static function render_field( array $args ): void {
		$values = self::get();
		printf(
			'<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> %4$s</label>',
			esc_attr( self::OPTION ),
			esc_attr( $args['key'] ),
			checked( $values[ $args['key'] ], true, false ),
			esc_html( $args['label'] )
		);
	}

	/**
	 * The settings form (administrators only, not in network admin). A broken option shows the defaults.
	 */
	public static function render_form(): void {
		if ( ! current_user_can( 'manage_options' ) || is_network_admin() || is_user_admin() ) {
			return;
		}
		self::register_fields_once();
		echo '<form method="post" action="options.php">';
		settings_fields( 'perfnotices' );
		do_settings_sections( 'perfnotices' );
		echo '<p>' . esc_html__( 'Developers can also define PERFORMANT_NOTICES_SHOW_ALL as true in wp-config.php.', 'performant-admin-notices-manager' ) . '</p>';
		submit_button();
		echo '</form>';
	}

	/**
	 * Make sure the section exists even when admin_init has not run (tests, odd call orders).
	 */
	private static function register_fields_once(): void {
		global $wp_settings_fields;
		if ( empty( $wp_settings_fields['perfnotices']['perfnotices_main'] ) ) {
			self::register_fields();
		}
	}

	/**
	 * Stored values when valid, else the defaults. The three v0.1 bools only.
	 *
	 * @return array<string, bool>
	 */
	public static function get(): array {
		if ( ! self::is_valid() ) {
			return self::defaults();
		}
		return self::sanitize_v01( get_option( self::OPTION ) );
	}

	/**
	 * False when the option is missing, not an array, or a required key is not a bool.
	 * Only the v0.1 keys decide this: a bad v0.2 value never switches capture on or off.
	 */
	public static function is_valid(): bool {
		$value = get_option( self::OPTION );
		return is_array( $value )
			&& isset( $value['show_all'], $value['keep_errors'] )
			&& is_bool( $value['show_all'] )
			&& is_bool( $value['keep_errors'] )
			&& ( ! array_key_exists( 'keep_data', $value ) || is_bool( $value['keep_data'] ) );
	}

	/**
	 * Cast the three v0.1 keys to bool, validate the v0.2 keys, drop everything else.
	 * A v0.2 key missing from the input keeps its stored value, so the v0.1 form cannot wipe it.
	 *
	 * @param mixed $input Raw value.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$input  = is_array( $input ) ? $input : self::get(); // A junk payload keeps the stored values, not all-false.
		$stored = get_option( self::OPTION );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = self::sanitize_v01( $input );
		foreach ( array_keys( self::v02_keys() ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$out[ $key ] = self::v02_value( $key, $input[ $key ] );
			} elseif ( array_key_exists( $key, $stored ) ) {
				$out[ $key ] = $stored[ $key ];
			}
		}
		return $out;
	}

	/**
	 * Cast the three v0.1 keys to bool.
	 *
	 * @param mixed $input Raw value.
	 * @return array<string, bool>
	 */
	private static function sanitize_v01( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( array_keys( self::defaults() ) as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] ) && 'false' !== $input[ $key ];
		}
		return $out;
	}

	/**
	 * The v0.2 keys, validated, defaults filled (SPEC §9). Network and user admin get the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function v02(): array {
		$stored = get_option( self::OPTION );
		$stored = is_array( $stored ) ? $stored : array();
		$apart  = is_network_admin() || is_user_admin();
		$out    = array();
		foreach ( array_keys( self::v02_keys() ) as $key ) {
			$out[ $key ] = self::v02_value( $key, ! $apart && array_key_exists( $key, $stored ) ? $stored[ $key ] : null );
		}
		return $out;
	}

	/**
	 * The v0.2 key names.
	 *
	 * @return array<string, true>
	 */
	private static function v02_keys(): array {
		return array(
			'source_rules'  => true,
			'capture_roles' => true,
			'menu_parent'   => true,
			'bubble_parent' => true,
			'order'         => true,
		);
	}

	/**
	 * One v0.2 value, validated; anything invalid (or null) gives the default.
	 *
	 * @param string $key   One of the v0.2 keys.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 */
	private static function v02_value( string $key, $value ) {
		switch ( $key ) {
			case 'source_rules':
				return self::valid_rules( $value );
			case 'capture_roles':
				return self::valid_roles( $value );
			case 'menu_parent':
				return in_array( $value, array( 'index.php', 'tools.php' ), true ) ? $value : 'index.php';
			case 'bubble_parent':
				return is_bool( $value ) ? $value : true;
			default:
				return in_array( $value, array( 'source', 'newest' ), true ) ? $value : 'source';
		}
	}

	/**
	 * Keep-rules: plugin:/theme: keys only, rule "keep", at most 200 entries.
	 *
	 * @param mixed $value Raw value.
	 * @return array<string, array{rule: string, label: string}>
	 */
	public static function valid_rules( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $value, 0, 200, true ) as $key => $rule ) {
			if ( ! is_string( $key ) || ! preg_match( '/^(plugin|theme):[a-z0-9._-]+$/i', $key ) || ! is_array( $rule ) || ( $rule['rule'] ?? null ) !== 'keep' ) {
				continue;
			}
			$label       = isset( $rule['label'] ) && is_string( $rule['label'] ) ? sanitize_text_field( $rule['label'] ) : '';
			$out[ $key ] = array(
				'rule'  => 'keep',
				'label' => mb_substr( $label, 0, 200 ),
			);
		}
		return $out;
	}

	/**
	 * Role slugs that exist, with administrator always in. Default: every role.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, string>
	 */
	public static function valid_roles( $value ): array {
		$known = array_keys( wp_roles()->get_names() );
		if ( ! is_array( $value ) ) {
			return $known;
		}
		$roles = array_values( array_intersect( $known, array_filter( $value, 'is_string' ) ) );
		return array_values( array_unique( array_merge( array( 'administrator' ), $roles ) ) );
	}
}
