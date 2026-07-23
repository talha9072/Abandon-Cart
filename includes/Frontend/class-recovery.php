<?php
/**
 * Recovery link handler. Restores a cart and pre-fills checkout.
 * SECURITY: never authenticates anyone. No auto-login, ever.
 *
 * @package CartRescue
 */

namespace CartRescue\Frontend;

use CartRescue\Settings;
use CartRescue\Data\EmailLogRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Handles ?cr_recover={token}&cr_e={log_token}.
 */
class Recovery {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'template_redirect', array( $this, 'handle' ), 5 );
	}

	/**
	 * Process a recovery link.
	 *
	 * @return void
	 */
	public function handle() {
		if ( empty( $_GET['cr_recover'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$token = sanitize_text_field( wp_unslash( $_GET['cr_recover'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$log_token = isset( $_GET['cr_e'] ) ? sanitize_text_field( wp_unslash( $_GET['cr_e'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			$this->bail();
		}

		$cart = cr_carts()->get_by_token( $token );
		if ( ! $cart || in_array( $cart->status, array( 'recovered', 'completed' ), true ) ) {
			$this->bail();
		}

		// Token expiry check against abandoned_at.
		$expiry_days = (int) Settings::get( 'recovery_expiry_days', 30 );
		if ( $expiry_days > 0 && $cart->abandoned_at ) {
			$expires = strtotime( $cart->abandoned_at . ' UTC' ) + $expiry_days * DAY_IN_SECONDS;
			if ( time() > $expires ) {
				$this->bail( __( 'This recovery link has expired.', 'cart-rescue' ) );
			}
		}

		// Log the click.
		$log = null;
		if ( $log_token ) {
			$log_repo = new EmailLogRepository();
			$log      = $log_repo->get_by_token( $log_token );
			if ( $log && (int) $log->cart_id === (int) $cart->id ) {
				$data = array( 'click_count' => (int) $log->click_count + 1 );
				$fmt  = array( '%d' );
				if ( empty( $log->clicked_at ) ) {
					$data['clicked_at'] = current_time( 'mysql', true );
					$fmt[]              = '%s';
				}
				$log_repo->update( $log->id, $data, $fmt );
				do_action( 'cr_email_clicked', (int) $log->id );
			}
		}

		$this->restore_cart( $cart, $log );

		// Store attribution markers in the session.
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'cr_cart_id', (int) $cart->id );
			if ( $log ) {
				WC()->session->set( 'cr_log_id', (int) $log->id );
			}
		}

		$redirect = 'cart' === Settings::get( 'restore_redirect' ) ? wc_get_cart_url() : wc_get_checkout_url();

		/**
		 * Filter the recovery redirect URL.
		 *
		 * @param string $redirect Redirect URL.
		 * @param object $cart     Cart row.
		 */
		$redirect = apply_filters( 'cr_recovery_url', $redirect, $cart, $log );

		wp_safe_redirect( $redirect, 302 );
		exit;
	}

	/**
	 * Restore cart contents, coupons, and pre-fill customer fields.
	 * Does NOT log the visitor in.
	 *
	 * @param object      $cart Cart row.
	 * @param object|null $log  Email log row (for coupon).
	 * @return void
	 */
	private function restore_cart( $cart, $log ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		CartSync::$restoring = true;
		WC()->cart->empty_cart();

		$items   = json_decode( (string) $cart->cart_contents, true );
		$skipped = array();

		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				$product_id   = (int) ( $item['product_id'] ?? 0 );
				$variation_id = (int) ( $item['variation_id'] ?? 0 );
				$qty          = max( 1, (int) ( $item['quantity'] ?? 1 ) );
				$variation    = isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array();
				$item_data    = isset( $item['cart_item_data'] ) && is_array( $item['cart_item_data'] ) ? $item['cart_item_data'] : array();

				$check_id = $variation_id ? $variation_id : $product_id;
				$product  = wc_get_product( $check_id );

				if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
					$skipped[] = isset( $item['name'] ) ? $item['name'] : ( '#' . $product_id );
					continue;
				}

				WC()->cart->add_to_cart( $product_id, $qty, $variation_id, $variation, $item_data );
			}
		}

		// Re-apply valid stored coupons.
		$coupons = json_decode( (string) $cart->applied_coupons, true );
		if ( is_array( $coupons ) ) {
			foreach ( $coupons as $code ) {
				$code = wc_format_coupon_code( $code );
				if ( $code && ! WC()->cart->has_discount( $code ) ) {
					$coupon = new \WC_Coupon( $code );
					if ( $coupon->get_id() && $coupon->is_valid() ) {
						WC()->cart->apply_coupon( $code );
					}
				}
			}
		}

		// Apply the email's generated coupon.
		if ( $log && ! empty( $log->coupon_code ) && ! WC()->cart->has_discount( $log->coupon_code ) ) {
			WC()->cart->apply_coupon( wc_format_coupon_code( $log->coupon_code ) );
		}

		// Pre-fill checkout fields into the customer session (no login).
		$this->prefill_customer( $cart );

		CartSync::$restoring = false;

		if ( ! empty( $skipped ) ) {
			wc_add_notice(
				sprintf(
					/* translators: %s: comma-separated product names. */
					__( 'Some items are no longer available and were not added back: %s', 'cart-rescue' ),
					esc_html( implode( ', ', $skipped ) )
				),
				'notice'
			);
		}
	}

	/**
	 * Populate WC customer props from stored billing/shipping fields.
	 *
	 * @param object $cart Cart row.
	 * @return void
	 */
	private function prefill_customer( $cart ) {
		if ( ! WC()->customer ) {
			return;
		}
		$billing = json_decode( (string) $cart->billing_fields, true );
		if ( ! is_array( $billing ) ) {
			$billing = array();
		}

		$map = array(
			'first_name' => 'set_billing_first_name',
			'last_name'  => 'set_billing_last_name',
			'company'    => 'set_billing_company',
			'address_1'  => 'set_billing_address_1',
			'address_2'  => 'set_billing_address_2',
			'city'       => 'set_billing_city',
			'state'      => 'set_billing_state',
			'postcode'   => 'set_billing_postcode',
			'country'    => 'set_billing_country',
			'phone'      => 'set_billing_phone',
		);
		foreach ( $map as $key => $method ) {
			if ( ! empty( $billing[ $key ] ) && method_exists( WC()->customer, $method ) ) {
				WC()->customer->{$method}( $billing[ $key ] );
			}
		}
		if ( $cart->email && is_email( $cart->email ) ) {
			WC()->customer->set_billing_email( $cart->email );
		}
		WC()->customer->save();
	}

	/**
	 * Redirect to the shop with a friendly notice.
	 *
	 * @param string $message Optional message.
	 * @return void
	 */
	private function bail( $message = '' ) {
		if ( '' === $message ) {
			$message = __( 'Sorry, that cart could not be found or has already been completed.', 'cart-rescue' );
		}
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( $message, 'notice' );
		}
		$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url();
		wp_safe_redirect( $shop, 302 );
		exit;
	}
}
