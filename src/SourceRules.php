<?php
/**
 * Per-source "keep where it is" rules (SPEC F10).
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

/**
 * SPEC §9 component 18: does a source's rule say "keep"? Rules are validated once per request.
 */
final class SourceRules {

	/**
	 * Validated rules for this request, or null before the first lookup.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $rules = null;

	/**
	 * Whether the rule for this source is "keep". Core and unknown sources never match.
	 *
	 * @param array{kind: string, slug: string} $source A SourceResolver result.
	 */
	public static function keeps( array $source ): bool {
		$kind = $source['kind'];
		if ( 'plugin' !== $kind && 'theme' !== $kind ) {
			return false;
		}
		$rules = self::rules();
		$key   = $kind . ':' . $source['slug'];
		return isset( $rules[ $key ] ) && 'keep' === ( $rules[ $key ]['rule'] ?? '' );
	}

	/**
	 * Forget the per-request cache (tests, and after settings change).
	 */
	public static function reset(): void {
		self::$rules = null;
	}

	/**
	 * The rules after the filter, validated with the Settings rules.
	 *
	 * @return array<string, mixed>
	 */
	private static function rules(): array {
		if ( null !== self::$rules ) {
			return self::$rules;
		}
		$stored = (array) Settings::v02()['source_rules'];

		/**
		 * Filters the per-source rules, keyed "plugin:slug" or "theme:slug". A non-array result is ignored.
		 *
		 * @param array<string, array{rule: string, label: string}> $stored The validated stored rules.
		 */
		$filtered = apply_filters( 'perfnotices_source_rules', $stored );
		// @phpstan-ignore function.alreadyNarrowedType
		self::$rules = is_array( $filtered ) ? Settings::valid_rules( $filtered ) : $stored;
		return self::$rules;
	}
}
