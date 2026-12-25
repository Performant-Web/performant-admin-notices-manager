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
	 * Stored values when valid, else the defaults.
	 *
	 * @return array<string, bool>
	 */
	public static function get(): array {
		if ( ! self::is_valid() ) {
			return self::defaults();
		}
		return self::sanitize( get_option( self::OPTION ) );
	}

	/**
	 * False when the option is missing, not an array, or a required key is not a bool.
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
	 * Cast the three keys to bool and drop everything else.
	 *
	 * @param mixed $input Raw value.
	 * @return array<string, bool>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( array_keys( self::defaults() ) as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] ) && 'false' !== $input[ $key ];
		}
		return $out;
	}
}
