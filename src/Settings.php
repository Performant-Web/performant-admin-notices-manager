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
