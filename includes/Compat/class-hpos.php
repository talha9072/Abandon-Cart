<?php
/**
 * HPOS compatibility helpers.
 *
 * @package CartRescue
 */

namespace CartRescue\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * HPOS is declared in the bootstrap; this holds any runtime helpers.
 */
class Hpos {

	/**
	 * Register hooks. (Declaration happens in cart-rescue.php.)
	 *
	 * @return void
	 */
	public function register() {
		// Reserved for HPOS-specific runtime behaviour.
	}

	/**
	 * Whether HPOS is the active order storage.
	 *
	 * @return bool
	 */
	public static function is_active() {
		if ( class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) ) {
			return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		}
		return false;
	}
}
