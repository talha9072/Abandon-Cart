<?php
/**
 * Hand-rolled PSR-4-style autoloader.
 *
 * Maps `CartRescue\Sub\Namespace\ClassName` to
 * `includes/Sub/Namespace/class-class-name.php`.
 *
 * @package CartRescue
 */

namespace CartRescue;

defined( 'ABSPATH' ) || exit;

/**
 * Autoloader for the CartRescue namespace.
 */
class Autoloader {

	/**
	 * Root namespace handled by this loader.
	 *
	 * @var string
	 */
	private const PREFIX = 'CartRescue\\';

	/**
	 * Base directory for the namespace prefix.
	 *
	 * @var string
	 */
	private static $base_dir = '';

	/**
	 * Register the autoloader with SPL.
	 *
	 * @return void
	 */
	public static function register() {
		self::$base_dir = CR_PATH . 'includes/';
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Attempt to load a class file.
	 *
	 * @param string $class Fully-qualified class name.
	 * @return void
	 */
	public static function load( $class ) {
		if ( 0 !== strpos( $class, self::PREFIX ) ) {
			return;
		}

		$relative = substr( $class, strlen( self::PREFIX ) );
		$parts    = explode( '\\', $relative );
		$class_nm = array_pop( $parts );

		$file_name = 'class-' . self::kebab( $class_nm ) . '.php';
		$path      = self::$base_dir;

		if ( ! empty( $parts ) ) {
			$path .= implode( '/', $parts ) . '/';
		}

		$full = $path . $file_name;

		if ( is_readable( $full ) ) {
			require_once $full;
		}
	}

	/**
	 * Convert a CamelCase class name to kebab-case.
	 *
	 * `EmailLogRepository` becomes `email-log-repository`.
	 *
	 * @param string $name Class short name.
	 * @return string
	 */
	private static function kebab( $name ) {
		$name = preg_replace( '/([a-z0-9])([A-Z])/', '$1-$2', $name );
		$name = preg_replace( '/([A-Z]+)([A-Z][a-z])/', '$1-$2', $name );
		return strtolower( $name );
	}
}
