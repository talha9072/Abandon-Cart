<?php
/**
 * Keeps the stored cart snapshot fresh as the shopper edits the cart.
 *
 * @package CartRescue
 */

namespace CartRescue\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Syncs cart changes to the existing row (only when a row exists).
 */
class CartSync {

	/**
	 * Flag set during our own recovery restore so we do not mark lost.
	 *
	 * @var bool
	 */
	public static $restoring = false;

	/**
	 * Register cart-change hooks.
	 *
	 * @return void
	 */
	public function register() {
		$events = array(
			'woocommerce_add_to_cart',
			'woocommerce_cart_item_removed',
			'woocommerce_cart_item_restored',
			'woocommerce_after_cart_item_quantity_update',
			'woocommerce_applied_coupon',
			'woocommerce_removed_coupon',
		);
		foreach ( $events as $event ) {
			add_action( $event, array( $this, 'sync' ), 30 );
		}
		add_action( 'woocommerce_cart_emptied', array( $this, 'on_emptied' ), 30 );
	}

	/**
	 * Update the existing row's snapshot. No-op if no row exists.
	 *
	 * @return void
	 */
	public function sync() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$row = $this->current_row();
		if ( ! $row ) {
			return;
		}
		// Throttle: skip if updated within 5 seconds.
		if ( strtotime( $row->updated_at . ' UTC' ) > time() - 5 ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$snapshot = CartSnapshot::build();
		cr_carts()->update(
			$row->id,
			array(
				'cart_contents'   => wp_json_encode( $snapshot ),
				'cart_item_count' => WC()->cart->get_cart_contents_count(),
				'cart_total'      => (float) WC()->cart->get_total( 'edit' ),
				'applied_coupons' => wp_json_encode( WC()->cart->get_applied_coupons() ),
				'currency'        => get_woocommerce_currency(),
			)
		);
		do_action( 'cr_cart_updated', (int) $row->id, $snapshot );
	}

	/**
	 * When the cart is emptied without an order and not by our restore, mark lost.
	 *
	 * @return void
	 */
	public function on_emptied() {
		if ( self::$restoring ) {
			return;
		}
		$row = $this->current_row();
		if ( ! $row ) {
			return;
		}
		if ( in_array( $row->status, array( 'active', 'abandoned' ), true ) ) {
			cr_carts()->set_status( $row->id, 'lost' );
			do_action( 'cr_cart_lost', (int) $row->id );
		}
	}

	/**
	 * Resolve the live row for the current visitor.
	 *
	 * @return object|null
	 */
	private function current_row() {
		$user_id     = get_current_user_id();
		$session_key = $user_id ? '' : cr_session_key( false );
		if ( ! $user_id && '' === $session_key ) {
			return null;
		}
		return cr_carts()->find_live( $user_id, $session_key );
	}
}
