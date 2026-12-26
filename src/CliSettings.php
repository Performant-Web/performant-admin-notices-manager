<?php
/**
 * What `wp admin-notices rule` and `roles` write to the settings (SPEC F13).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * SPEC §9 component 22: validates and stores keep-rules and capture roles, so the CLI stores nothing the screen could not.
 */
final class CliSettings {

	/**
	 * Store or remove one rule. Nothing changes on an error.
	 *
	 * @param string $source plugin:<slug> or theme:<slug>.
	 * @param string $value  keep or collect.
	 * @return string|null Null on success, otherwise the error message.
	 */
	public function set_rule( string $source, string $value ): ?string {
		if ( 0 === strpos( $source, 'core:' ) || 'unknown' === $source || 0 === strpos( $source, 'unknown:' ) ) {
			return "WordPress's own notices always stay where they are.";
		}
		if ( ! preg_match( '/^(plugin|theme):[a-z0-9._-]+$/i', $source ) ) {
			return 'Use plugin:<slug> or theme:<slug>, as rule list prints it.';
		}
		if ( 'keep' !== $value && 'collect' !== $value ) {
			return 'Use keep or collect.';
		}
		$rules = $this->stored_rules();
		if ( ! isset( $rules[ $source ] ) && ! $this->installed( $source ) ) {
			return $source . ' is not an installed plugin or theme.';
		}
		if ( 'collect' === $value ) {
			unset( $rules[ $source ] );
		} elseif ( isset( $rules[ $source ] ) ) {
			return null;
		} elseif ( count( $rules ) >= 200 ) {
			return 'At most 200 rules.';
		} else {
			$rules[ $source ] = array(
				'rule'  => 'keep',
				'label' => $this->source_label( $source ),
			);
		}
		$this->save( 'source_rules', $rules );
		return null;
	}

	/**
	 * Store the capture roles: those given plus administrator. Nothing changes on an error.
	 *
	 * @param string $csv Comma-separated role slugs.
	 * @return string|null Null on success, otherwise the error message.
	 */
	public function set_roles( string $csv ): ?string {
		$roles = array_values( array_unique( array_filter( array_map( 'trim', explode( ',', $csv ) ) ) ) );
		if ( ! $roles ) {
			return 'Give at least one role, comma-separated.';
		}
		$known = array_keys( wp_roles()->get_names() );
		foreach ( $roles as $role ) {
			if ( ! in_array( $role, $known, true ) ) {
				return 'No such role: ' . $role . '.';
			}
		}
		$this->save( 'capture_roles', array_values( array_unique( array_merge( $roles, array( 'administrator' ) ) ) ) );
		return null;
	}

	/**
	 * Rows for rule list, sorted by source.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function rule_rows(): array {
		$rules = $this->stored_rules();
		ksort( $rules );
		$rows = array();
		foreach ( $rules as $key => $rule ) {
			$rows[] = array(
				'source' => $key,
				'label'  => $rule['label'],
				'rule'   => $rule['rule'],
			);
		}
		return $rows;
	}

	/**
	 * Whether a rule is stored for the source.
	 *
	 * @param string $source Source key.
	 */
	public function has_rule( string $source ): bool {
		return isset( $this->stored_rules()[ $source ] );
	}

	/**
	 * The stored, validated rules.
	 *
	 * @return array<string, array{rule: string, label: string}>
	 */
	private function stored_rules(): array {
		$stored = get_option( Settings::OPTION );
		return Settings::valid_rules( is_array( $stored ) ? ( $stored['source_rules'] ?? array() ) : array() );
	}

	/**
	 * Write one v0.2 key, keeping every other stored key.
	 *
	 * @param string $key   Settings key.
	 * @param mixed  $value Validated value.
	 */
	private function save( string $key, $value ): void {
		$stored = get_option( Settings::OPTION );
		$stored = is_array( $stored ) && Settings::is_valid() ? $stored : Settings::get();

		$stored[ $key ] = $value;
		update_option( Settings::OPTION, $stored );
		SourceRules::reset();
	}

	/**
	 * Whether the plugin folder (or single file) or the theme is installed.
	 *
	 * @param string $source plugin:<slug> or theme:<slug>.
	 */
	private function installed( string $source ): bool {
		list( $kind, $slug ) = explode( ':', $source, 2 );
		if ( 'theme' === $kind ) {
			return wp_get_theme( $slug )->exists();
		}
		$label = $this->source_label( $source );
		return 0 !== strpos( $label, 'Removed plugin (' );
	}

	/**
	 * Display name of a "kind:slug" key.
	 *
	 * @param string $source Source key.
	 */
	public function source_label( string $source ): string {
		list( $kind, $slug ) = explode( ':', $source, 2 );
		return SourceResolver::label(
			array(
				'kind' => $kind,
				'slug' => $slug,
			)
		);
	}
}
