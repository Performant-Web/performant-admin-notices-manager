<?php
/**
 * Works out where a notice callback lives.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

use Closure;
use ReflectionFunction;
use ReflectionMethod;
use Throwable;

/**
 * SPEC §9 component 3: callback in, source out (core, plugin, theme or unknown), cached per request.
 */
final class SourceResolver {

	/**
	 * Sources by normalised file path.
	 *
	 * @var array<string, array{kind: string, slug: string}>
	 */
	private static array $cache = array();

	/**
	 * Where a callback was defined.
	 *
	 * @param mixed $callback Any callable shape.
	 * @return array{kind: string, slug: string}
	 */
	public static function resolve( $callback ): array {
		$file = self::file_of( $callback );
		if ( '' === $file ) {
			return self::filtered( self::unknown(), $callback, $file );
		}
		if ( ! isset( self::$cache[ $file ] ) ) {
			self::$cache[ $file ] = self::from_path( $file );
		}
		return self::filtered( self::$cache[ $file ], $callback, $file );
	}

	/**
	 * A display name for a source.
	 *
	 * @param array<string, string> $source A result of resolve().
	 */
	public static function label( array $source ): string {
		$kind = $source['kind'] ?? 'unknown';
		$slug = (string) ( $source['slug'] ?? '' );
		if ( 'core' === $kind ) {
			return __( 'WordPress', 'performant-admin-notices-manager' );
		}
		if ( 'plugin' === $kind ) {
			return self::plugin_label( $slug );
		}
		if ( 'theme' === $kind ) {
			$theme = wp_get_theme( $slug );
			if ( $theme->exists() ) {
				return (string) $theme->get( 'Name' );
			}
			/* translators: %s: theme folder name. */
			return sprintf( __( 'Removed theme (%s)', 'performant-admin-notices-manager' ), $slug );
		}
		return __( 'Unknown source', 'performant-admin-notices-manager' );
	}

	/**
	 * Plugin name from its header, or a "removed" label.
	 *
	 * @param string $slug Plugin folder or single-file name.
	 */
	private static function plugin_label( string $slug ): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $path => $data ) {
			$dir = dirname( $path );
			$id  = '.' === $dir ? basename( $path, '.php' ) : $dir;
			if ( $id === $slug && '' !== $data['Name'] ) {
				return $data['Name'];
			}
		}
		/* translators: %s: plugin folder name. */
		return sprintf( __( 'Removed plugin (%s)', 'performant-admin-notices-manager' ), $slug );
	}

	/**
	 * Let a developer correct the attribution; ignore a result without a valid kind.
	 *
	 * @param array{kind: string, slug: string} $source   Computed source.
	 * @param mixed                             $callback The callback.
	 * @param string                            $file     Its file.
	 * @return array{kind: string, slug: string}
	 */
	private static function filtered( array $source, $callback, string $file ): array {
		$result = apply_filters( 'perfnotices_sources', $source, $callback, $file );
		if ( is_array( $result ) && isset( $result['kind'] ) && in_array( $result['kind'], array( 'core', 'plugin', 'theme', 'unknown' ), true ) ) {
			return array(
				'kind' => $result['kind'],
				'slug' => (string) ( $result['slug'] ?? '' ),
			);
		}
		return $source;
	}

	/**
	 * The normalised file a callback is defined in, or '' when reflection cannot tell.
	 *
	 * @param mixed $callback Any callable shape.
	 */
	private static function file_of( $callback ): string {
		try {
			if ( is_string( $callback ) && str_contains( $callback, '::' ) ) {
				$callback = explode( '::', $callback, 2 );
			}
			if ( is_array( $callback ) && 2 === count( $callback ) ) {
				$reflection = new ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( $callback instanceof Closure || is_string( $callback ) ) {
				$reflection = new ReflectionFunction( $callback );
			} elseif ( is_object( $callback ) ) {
				$reflection = new ReflectionMethod( $callback, '__invoke' );
			} else {
				return '';
			}
			$file = $reflection->getFileName();
		} catch ( Throwable $e ) {
			return '';
		}
		return is_string( $file ) ? self::normalize( $file ) : '';
	}

	/**
	 * Normalise a path, resolving symlinks when the path exists.
	 *
	 * @param string $path A file or folder.
	 */
	private static function normalize( string $path ): string {
		$real = realpath( $path );
		return wp_normalize_path( false === $real ? $path : $real );
	}

	/**
	 * Source for a file path.
	 *
	 * @param string $file Normalised path.
	 * @return array{kind: string, slug: string}
	 */
	private static function from_path( string $file ): array {
		$core = array( ABSPATH . 'wp-admin/', ABSPATH . 'wp-includes/' );
		foreach ( $core as $dir ) {
			if ( self::under( $file, $dir ) !== null ) {
				return array(
					'kind' => 'core',
					'slug' => '',
				);
			}
		}
		$plugin_dirs = array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR );
		foreach ( $plugin_dirs as $dir ) {
			$rest = self::under( $file, $dir );
			if ( null !== $rest ) {
				return array(
					'kind' => 'plugin',
					'slug' => self::first_part( $rest ),
				);
			}
		}
		foreach ( self::theme_roots() as $dir ) {
			$rest = self::under( $file, $dir );
			if ( null !== $rest ) {
				return array(
					'kind' => 'theme',
					'slug' => self::first_part( $rest ),
				);
			}
		}
		return self::unknown();
	}

	/**
	 * The part of $file below $dir, or null when it is not inside.
	 *
	 * @param string $file Normalised file.
	 * @param string $dir  A folder.
	 */
	private static function under( string $file, string $dir ): ?string {
		$dir = trailingslashit( self::normalize( $dir ) );
		return str_starts_with( $file, $dir ) ? substr( $file, strlen( $dir ) ) : null;
	}

	/**
	 * Folder name, or file name without .php for a single file.
	 *
	 * @param string $rest Path below a plugin or theme root.
	 */
	private static function first_part( string $rest ): string {
		$parts = explode( '/', $rest, 2 );
		return isset( $parts[1] ) ? $parts[0] : basename( $parts[0], '.php' );
	}

	/**
	 * The unknown source.
	 *
	 * @return array{kind: string, slug: string}
	 */
	private static function unknown(): array {
		return array(
			'kind' => 'unknown',
			'slug' => '',
		);
	}

	/**
	 * Every registered theme directory.
	 *
	 * @return string[]
	 */
	private static function theme_roots(): array {
		global $wp_theme_directories;
		$roots   = is_array( $wp_theme_directories ) ? $wp_theme_directories : array();
		$roots[] = get_theme_root();
		return array_unique( $roots );
	}

	/**
	 * Cache size, for tests.
	 */
	public static function cache_size(): int {
		return count( self::$cache );
	}

	/**
	 * Empty the cache, for tests.
	 */
	public static function reset_cache(): void {
		self::$cache = array();
	}
}
