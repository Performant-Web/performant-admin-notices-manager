<?php
/**
 * Makes held notice markup safe to print again.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

use WP_HTML_Tag_Processor;

/**
 * SPEC §9 component 8: stored markup in, safe markup out. Pure: no storage, no output.
 *
 * Storage keeps the original (SPEC §13), so a change here applies to every held notice on the next read.
 */
final class Sanitiser {

	/**
	 * Tags that stay out even when core's post list allows them: form controls and embedded content (SPEC §13).
	 */
	private const BLOCKED = array( 'script', 'style', 'form', 'input', 'select', 'textarea', 'iframe', 'object', 'embed' );

	/**
	 * Attributes that can carry a script URL.
	 */
	private const URL_ATTRIBUTES = array( 'href', 'src', 'action', 'formaction', 'xlink:href', 'data', 'poster', 'background' );

	/**
	 * Filter held markup for printing.
	 *
	 * @param string $markup The notice as it was captured.
	 * @return array{html: string, removed: bool} Safe markup, and whether anything was taken out of it.
	 */
	public static function clean( string $markup ): array {
		$allowed = self::allowed_tags();
		$removed = self::has_removed( $markup, $allowed );
		$html    = wp_kses( self::strip_script_urls( $markup ), $allowed, wp_allowed_protocols() );
		$html    = self::drop_dismissible( $html );

		return array(
			'html'    => force_balance_tags( $html ),
			'removed' => $removed,
		);
	}

	/**
	 * Core's post list, plus button, minus the blocked tags.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function allowed_tags(): array {
		$tags           = wp_kses_allowed_html( 'post' );
		$tags['button'] = array(
			'type'             => true,
			'class'            => true,
			'id'               => true,
			'title'            => true,
			'aria-label'       => true,
			'aria-describedby' => true,
			'aria-expanded'    => true,
			'data-*'           => true,
		);
		foreach ( self::BLOCKED as $name ) {
			unset( $tags[ $name ] );
		}
		return $tags;
	}

	/**
	 * True when the input has a tag outside the allow list, an event handler, or a script URL.
	 *
	 * Checked on the input, not the output, so re-quoting by wp_kses does not count as a removal.
	 *
	 * @param string                             $markup  Captured markup.
	 * @param array<string, array<string, bool>> $allowed Allowed tags.
	 * @return bool
	 */
	private static function has_removed( string $markup, array $allowed ): bool {
		$tags = new WP_HTML_Tag_Processor( $markup );
		while ( $tags->next_tag() ) {
			$name = strtolower( (string) $tags->get_tag() );
			if ( ! isset( $allowed[ $name ] ) || self::has_unsafe_attribute( $tags ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * An event handler attribute, or a URL that starts with javascript:.
	 *
	 * @param WP_HTML_Tag_Processor $tags Positioned on an opening tag.
	 */
	private static function has_unsafe_attribute( WP_HTML_Tag_Processor $tags ): bool {
		if ( $tags->get_attribute_names_with_prefix( 'on' ) ) {
			return true;
		}
		foreach ( self::URL_ATTRIBUTES as $name ) {
			if ( self::is_script_url( $tags->get_attribute( $name ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Drops URL attributes that start with javascript:, before wp_kses would keep the rest of the URL.
	 *
	 * @param string $markup Captured markup.
	 */
	private static function strip_script_urls( string $markup ): string {
		$tags = new WP_HTML_Tag_Processor( $markup );
		while ( $tags->next_tag() ) {
			foreach ( self::URL_ATTRIBUTES as $name ) {
				if ( self::is_script_url( $tags->get_attribute( $name ) ) ) {
					$tags->remove_attribute( $name );
				}
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Browsers ignore control characters and spaces inside a scheme, so those are removed before the check.
	 *
	 * @param string|bool|null $value An attribute value, as WP_HTML_Tag_Processor returns it.
	 */
	private static function is_script_url( $value ): bool {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$scheme = (string) preg_replace( '/[\x00-\x20]+/', '', strtolower( $value ) );
		return str_starts_with( $scheme, 'javascript:' );
	}

	/**
	 * Takes is-dismissible off the class lists, so WordPress's common.js adds no close button in the panel.
	 *
	 * @param string $html Markup after wp_kses.
	 */
	private static function drop_dismissible( string $html ): string {
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$class = $tags->get_attribute( 'class' );
			if ( ! is_string( $class ) || ! str_contains( $class, 'is-dismissible' ) ) {
				continue;
			}
			$kept = array_diff( (array) preg_split( '/\s+/', trim( $class ) ), array( 'is-dismissible' ) );
			if ( $kept ) {
				$tags->set_attribute( 'class', implode( ' ', $kept ) );
			} else {
				$tags->remove_attribute( 'class' );
			}
		}
		return $tags->get_updated_html();
	}
}
