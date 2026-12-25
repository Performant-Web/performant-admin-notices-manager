<?php
/**
 * The few WP-CLI functions Cli uses, so PHPStan can see them (WP-CLI is not a dependency).
 *
 * @package Performant\AdminNoticesManager
 */

namespace {
	class WP_CLI {
		/**
		 * @param string $name    Command name.
		 * @param mixed  $command Class, closure or function.
		 */
		public static function add_command( $name, $command ): void {}

		/** @param string $message Message. */
		public static function log( $message ): void {}

		/** @param string $message Message. */
		public static function success( $message ): void {}

		/**
		 * @param string $message Message.
		 * @return never
		 */
		public static function error( $message ) {
			exit( 1 );
		}
	}
}

namespace WP_CLI\Utils {
	/**
	 * @param string                           $format Format.
	 * @param array<int, array<string, mixed>> $items  Rows.
	 * @param array<int, string>               $fields Columns.
	 */
	function format_items( $format, $items, $fields ): void {}
}
