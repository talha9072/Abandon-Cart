<?php
/**
 * WPML / Polylang awareness (language captured per cart).
 *
 * @package CartRescue
 */

namespace CartRescue\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal multilingual support: records and can switch locale.
 */
class Multilingual {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		// Language is stored on capture; hook reserved for future template
		// localization in Pro.
	}

	/**
	 * Current site language code.
	 *
	 * @return string
	 */
	public static function current_language() {
		if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
			return (string) ICL_LANGUAGE_CODE;
		}
		if ( function_exists( 'pll_current_language' ) ) {
			return (string) pll_current_language();
		}
		return get_locale();
	}
}
