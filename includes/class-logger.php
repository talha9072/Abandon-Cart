<?php
/**
 * Thin wrapper over the WooCommerce logger.
 *
 * @package CartRescue
 */

namespace CartRescue;

defined( 'ABSPATH' ) || exit;

/**
 * Logging helper. Never logs PII (emails); log cart IDs instead.
 */
class Logger {

	/**
	 * Log source/context slug.
	 *
	 * @var string
	 */
	private const SOURCE = 'cart-rescue';

	/**
	 * Write a log line, honouring the debug setting for non-error levels.
	 *
	 * @param string $message Message.
	 * @param string $level   One of emergency|alert|critical|error|warning|notice|info|debug.
	 * @return void
	 */
	public static function log( $message, $level = 'info' ) {
		$always = in_array( $level, array( 'emergency', 'alert', 'critical', 'error' ), true );
		if ( ! $always && ! Settings::is( 'debug_logging' ) ) {
			return;
		}
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		$logger = wc_get_logger();
		$logger->log( $level, (string) $message, array( 'source' => self::SOURCE ) );
	}

	/**
	 * Convenience: error level.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public static function error( $message ) {
		self::log( $message, 'error' );
	}

	/**
	 * Convenience: debug level.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public static function debug( $message ) {
		self::log( $message, 'debug' );
	}
}
