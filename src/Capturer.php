<?php
/**
 * Runs one notice callback and sorts what it printed.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager;

use Throwable;

/**
 * SPEC §9 component 5: output buffering around a callback; fails open (§6.5).
 */
final class Capturer {

	/**
	 * Receives each captured notice.
	 *
	 * @var callable
	 */
	private $collect;

	/**
	 * Constructor.
	 *
	 * @param callable $collect Called with a notice plus 'hook' and 'source'.
	 */
	public function __construct( callable $collect ) {
		$this->collect = $collect;
	}

	/**
	 * Run a callback; print what is kept, hand the rest to the collector.
	 *
	 * @param mixed             $callback The original callback.
	 * @param array<int, mixed> $args     Arguments for it.
	 * @param string            $hook     The hook it is on.
	 */
	public function run( $callback, array $args, string $hook ): void {
		$base   = ob_get_level();
		$failed = null;
		ob_start();
		try {
			call_user_func_array( $callback, $args );
		} catch ( Throwable $e ) {
			$failed = $e;
		}
		$output = $this->close( $base );
		if ( null !== $failed ) {
			$this->fail_open( $failed, $output );
			return;
		}
		$this->sort( $callback, $output, $hook );
	}

	/**
	 * Close only the buffer opened here, plus any the callback left open on top of it.
	 *
	 * A callback that closes a buffer below ours (SPEC §11) cannot be undone: its output goes
	 * where PHP sends it, and this returns ''. The callbacks after it still run and are captured.
	 *
	 * @param int $base Buffer level before ours.
	 */
	private function close( int $base ): string {
		while ( ob_get_level() > $base + 1 ) {
			ob_end_flush();
		}
		if ( ob_get_level() === $base + 1 ) {
			return (string) ob_get_clean();
		}
		return ''; // The callback closed our buffer itself; its output went with it.
	}

	/**
	 * Parse the output, print kept notices, collect the others.
	 *
	 * @param mixed  $callback The callback.
	 * @param string $output   What it printed.
	 * @param string $hook     The hook.
	 */
	private function sort( $callback, string $output, string $hook ): void {
		$done = 0;
		try {
			$source  = SourceResolver::resolve( $callback );
			$notices = NoticeParser::parse( $output, $source );
			foreach ( $notices as $notice ) {
				if ( KeepInPlaceRules::keeps_notice( $notice ) ) {
					echo $notice['markup']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed exactly as the other plugin printed it, where it was.
				} else {
					$extra = array(
						'hook'   => $hook,
						'source' => $source,
					);
					call_user_func( $this->collect, $notice + $extra );
				}
				++$done;
			}
		} catch ( Throwable $e ) {
			$this->log( $e );
			// Print what has not been handled yet: nothing is lost, nothing twice.
			echo isset( $notices ) ? implode( '', array_column( array_slice( $notices, $done ), 'markup' ) ) : $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Unchanged output.
		}
	}

	/**
	 * Print what the callback printed before it failed, and note the error.
	 *
	 * @param Throwable $e      The error.
	 * @param string    $output Output so far.
	 */
	private function fail_open( Throwable $e, string $output ): void {
		$this->log( $e );
		echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Unchanged output.
	}

	/**
	 * Log to the error log only when WP_DEBUG_LOG is on; never on screen.
	 *
	 * @param Throwable $e The error.
	 */
	private function log( Throwable $e ): void {
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'Admin Notices Manager: a notice callback failed and was left in place: ' . get_class( $e ) . ': ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug log only.
		}
	}
}
