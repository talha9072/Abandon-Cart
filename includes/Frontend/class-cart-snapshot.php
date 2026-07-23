<?php
/**
 * Builds a normalized, JSON-serializable snapshot of the WooCommerce cart.
 *
 * @package CartRescue
 */

namespace CartRescue\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Cart snapshot builder. Never stores the raw WC cart object.
 */
class CartSnapshot {

	/**
	 * Build a normalized item array from the live WC cart.
	 *
	 * @return array[]
	 */
	public static function build() {
		$items = array();
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $items;
		}

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$image_id = $product->get_image_id();

			$items[] = array(
				'product_id'     => (int) ( $cart_item['product_id'] ?? 0 ),
				'variation_id'   => (int) ( $cart_item['variation_id'] ?? 0 ),
				'variation'      => self::clean_variation( $cart_item['variation'] ?? array() ),
				'quantity'       => (int) ( $cart_item['quantity'] ?? 1 ),
				'line_subtotal'  => wc_format_decimal( $cart_item['line_subtotal'] ?? 0, wc_get_price_decimals() ),
				'line_total'     => wc_format_decimal( $cart_item['line_total'] ?? 0, wc_get_price_decimals() ),
				'name'           => $product->get_name(),
				'sku'            => $product->get_sku(),
				'permalink'      => $product->get_permalink(),
				'image_id'       => (int) $image_id,
				'cart_item_data' => self::clean_item_data( $cart_item ),
			);
		}

		/**
		 * Filter the cart snapshot before it is stored.
		 *
		 * @param array[] $items   Normalized items.
		 * @param object  $wc_cart WC cart object.
		 */
		return apply_filters( 'cr_cart_snapshot', $items, WC()->cart );
	}

	/**
	 * Keep only scalar variation attributes.
	 *
	 * @param array $variation Variation array.
	 * @return array
	 */
	private static function clean_variation( $variation ) {
		$out = array();
		if ( ! is_array( $variation ) ) {
			return $out;
		}
		foreach ( $variation as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$out[ sanitize_text_field( (string) $key ) ] = sanitize_text_field( (string) $value );
			}
		}
		return $out;
	}

	/**
	 * Extract JSON-serializable extras from a cart item (add-ons etc.).
	 *
	 * @param array $cart_item Raw cart item.
	 * @return array
	 */
	private static function clean_item_data( $cart_item ) {
		$reserved = array( 'product_id', 'variation_id', 'variation', 'quantity', 'data', 'line_subtotal', 'line_subtotal_tax', 'line_total', 'line_tax', 'line_tax_data', 'key', 'data_hash' );
		$extras   = array();
		foreach ( $cart_item as $key => $value ) {
			if ( in_array( $key, $reserved, true ) ) {
				continue;
			}
			if ( self::is_serializable( $value ) ) {
				$extras[ $key ] = $value;
			}
		}
		return $extras;
	}

	/**
	 * Whether a value can be safely JSON-encoded (no objects/resources).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_serializable( $value ) {
		if ( is_scalar( $value ) || null === $value ) {
			return true;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $v ) {
				if ( ! self::is_serializable( $v ) ) {
					return false;
				}
			}
			return true;
		}
		return false;
	}
}
