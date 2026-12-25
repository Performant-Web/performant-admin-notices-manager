<?php
/**
 * Splits captured notice output into notices.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

use WP_HTML_Tag_Processor;

/**
 * SPEC §9 component 6: captured markup in, a list of notices out. Pure: no hooks, storage or sanitising.
 */
final class NoticeParser {

	private const VOID = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr' );

	private const RAW_TEXT = array( 'script', 'style', 'textarea', 'title' );

	/**
	 * Legacy and current notice classes, in the order they are checked.
	 */
	private const TYPES = array(
		'error'   => array( 'notice-error', 'error' ),
		'warning' => array( 'notice-warning', 'update-nag' ),
		'success' => array( 'notice-success', 'updated' ),
		'info'    => array( 'notice-info' ),
	);

	/**
	 * Parse one callback's output.
	 *
	 * @param string                $output Captured output.
	 * @param array<string, string> $source A result of SourceResolver::resolve().
	 * @return array<int, array{markup: string, type: string, classes: string[], text: string, hash: string}>
	 */
	public static function parse( string $output, array $source ): array {
		$output  = (string) wp_check_invalid_utf8( $output, true );
		$notices = array();
		foreach ( self::split( $output ) as $markup ) {
			$notices[] = self::build( $markup, $source );
		}
		return $notices;
	}

	/**
	 * Top-level pieces of the output: each element, and each run of text between them.
	 *
	 * Offsets come from a small tag scanner so the markup is kept byte for byte.
	 *
	 * @param string $output Valid UTF-8 output.
	 * @return string[]
	 */
	private static function split( string $output ): array {
		$pattern = '/<!--.*?-->|<(\/?)([a-zA-Z][^\s\/>]*)((?>"[^"]*"|\'[^\']*\'|[^\'">]+)*+)>/s';
		preg_match_all( $pattern, $output, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

		$pieces = array();
		$stack  = array();
		$cursor = 0;
		$start  = 0;
		$skip   = 0;
		foreach ( $matches as $m ) {
			$offset = $m[0][1];
			if ( $offset < $skip || ! isset( $m[2] ) ) {
				continue; // Inside raw text, or a comment.
			}
			$name   = strtolower( $m[2][0] );
			$length = strlen( $m[0][0] );
			if ( '' === ( $m[1][0] ?? '' ) ) {
				if ( ! $stack ) {
					self::add_text( $pieces, substr( $output, $cursor, $offset - $cursor ) );
					$start = $offset;
				}
				if ( in_array( $name, self::RAW_TEXT, true ) ) {
					$close = stripos( $output, '</' . $name, $offset + $length );
					$skip  = false === $close ? strlen( $output ) : $close;
				}
				$void = in_array( $name, self::VOID, true ) || '/' === substr( $m[3][0] ?? '', -1 );
				if ( $void ) {
					if ( ! $stack ) {
						$cursor   = $offset + $length;
						$pieces[] = substr( $output, $start, $cursor - $start );
					}
					continue;
				}
				$stack[] = $name;
				continue;
			}
			$pos = array_search( $name, array_reverse( $stack, true ), true );
			if ( false === $pos ) {
				continue; // A stray closing tag.
			}
			$stack = array_slice( $stack, 0, $pos );
			if ( ! $stack ) {
				$cursor   = $offset + $length;
				$pieces[] = substr( $output, $start, $cursor - $start );
			}
		}
		if ( $stack ) {
			$pieces[] = substr( $output, $start ); // Never closed: keep the rest.
		} else {
			self::add_text( $pieces, substr( $output, $cursor ) );
		}
		return $pieces;
	}

	/**
	 * Keep a run of text outside any element, unless it is only whitespace and comments.
	 *
	 * Comments are not visible output, so a run that holds nothing else is not a notice.
	 * A kept run is stored unchanged, comments included, because markup is never rewritten.
	 *
	 * @param string[] $pieces Pieces so far.
	 * @param string   $text   The text.
	 */
	private static function add_text( array &$pieces, string $text ): void {
		if ( '' !== trim( (string) preg_replace( '/<!--.*?-->/s', '', $text ) ) ) {
			$pieces[] = $text;
		}
	}

	/**
	 * One notice from a piece of markup.
	 *
	 * @param string                $markup Markup as printed.
	 * @param array<string, string> $source The source.
	 * @return array{markup: string, type: string, classes: string[], text: string, hash: string}
	 */
	private static function build( string $markup, array $source ): array {
		$classes = self::classes_of( $markup );
		$type    = self::type_of( $classes );
		$text    = self::collapse( html_entity_decode( wp_strip_all_tags( $markup ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$basis   = '' === $text ? self::collapse( $markup ) : $text;
		$hash    = hash( 'sha256', ( $source['kind'] ?? '' ) . '|' . ( $source['slug'] ?? '' ) . '|' . $type . '|' . $basis );
		return compact( 'markup', 'type', 'classes', 'text', 'hash' );
	}

	/**
	 * Classes on the top-level element, if the piece starts with one.
	 *
	 * @param string $markup Markup.
	 * @return string[]
	 */
	private static function classes_of( string $markup ): array {
		if ( '<' !== substr( ltrim( $markup ), 0, 1 ) ) {
			return array();
		}
		$tags = new WP_HTML_Tag_Processor( $markup );
		if ( ! $tags->next_tag() ) {
			return array();
		}
		$class = $tags->get_attribute( 'class' );
		return is_string( $class ) ? array_values( array_filter( (array) preg_split( '/\s+/', $class ) ) ) : array();
	}

	/**
	 * The notice type for a set of classes.
	 *
	 * @param string[] $classes Classes.
	 */
	private static function type_of( array $classes ): string {
		foreach ( self::TYPES as $type => $names ) {
			if ( array_intersect( $names, $classes ) ) {
				return $type;
			}
		}
		return 'none';
	}

	/**
	 * Collapse whitespace to single spaces and trim.
	 *
	 * @param string $text Text.
	 */
	private static function collapse( string $text ): string {
		return trim( (string) preg_replace( '/[\s\x{A0}]+/u', ' ', $text ) );
	}
}
