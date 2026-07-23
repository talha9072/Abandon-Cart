<?php
/**
 * Attributes completed orders back to abandoned carts.
 *
 * @package CartRescue
 */

namespace CartRescue\Orders;

use CartRescue\Data\StatsRepository;
use CartRescue\Data\EmailLogRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves which cart an order belongs to and records the recovery.
 */
class Attribution {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_order' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_order' ), 10, 1 );
		add_action( 'woocommerce_payment_complete', array( $this, 'on_order' ), 10, 1 );
	}

	/**
	 * Handle a newly created/paid order.
	 *
	 * @param int|\WC_Order $order Order ID or object.
	 * @return void
	 */
	public function on_order( $order ) {
		$order = is_a( $order, 'WC_Order' ) ? $order : wc_get_order( $order );
		if ( ! $order ) {
			return;
		}

		// Idempotency: only attribute once.
		if ( 'yes' === $order->get_meta( '_cr_processed' ) ) {
			return;
		}

		$cart = $this->resolve_cart( $order );
		if ( ! $cart ) {
			$order->update_meta_data( '_cr_processed', 'yes' );
			$order->save();
			return;
		}

		$log_repo = new EmailLogRepository();
		$stats    = new StatsRepository();
		$any_sent = $log_repo->any_sent_for_cart( (int) $cart->id );

		$now = current_time( 'mysql', true );

		if ( $any_sent ) {
			cr_carts()->set_status(
				$cart->id,
				'recovered',
				array(
					'order_id'        => $order->get_id(),
					'recovered_total' => (float) $order->get_total(),
					'recovered_at'    => $now,
				)
			);
			$stats->update_product_status( (int) $cart->id, 'recovered' );
			$order->update_meta_data( '_cr_recovered', 'yes' );

			// Find the template/coupon that did the work (last sent).
			$logs = $log_repo->for_cart( (int) $cart->id );
			foreach ( array_reverse( $logs ) as $log ) {
				if ( 'sent' === $log->status ) {
					$order->update_meta_data( '_cr_template_id', (int) $log->template_id );
					if ( $log->coupon_code ) {
						$order->update_meta_data( '_cr_coupon_code', $log->coupon_code );
					}
					break;
				}
			}
			do_action( 'cr_cart_recovered', (int) $cart->id, $order->get_id() );
		} else {
			// Organic conversion — do not claim credit.
			cr_carts()->set_status(
				$cart->id,
				'completed',
				array(
					'order_id'     => $order->get_id(),
					'recovered_at' => $now,
				)
			);
		}

		$order->update_meta_data( '_cr_cart_id', (int) $cart->id );
		$order->update_meta_data( '_cr_processed', 'yes' );
		$order->save();

		// Cancel remaining scheduled emails for this cart and email.
		$log_repo->cancel_scheduled_for_cart( (int) $cart->id, 'order_placed' );
		$this->settle_other_carts( $cart->email, (int) $cart->id );

		$stats->bust_cache();
	}

	/**
	 * Determine which cart row an order belongs to.
	 *
	 * @param \WC_Order $order Order.
	 * @return object|null
	 */
	private function resolve_cart( $order ) {
		// 1. Session marker from a recovery link.
		if ( function_exists( 'WC' ) && WC()->session ) {
			$cart_id = (int) WC()->session->get( 'cr_cart_id' );
			if ( $cart_id ) {
				$cart = cr_carts()->get( $cart_id );
				if ( $cart ) {
					WC()->session->set( 'cr_cart_id', null );
					return $cart;
				}
			}
		}

		// 2. Session key cookie.
		$session_key = cr_session_key( false );
		if ( $session_key ) {
			$cart = cr_carts()->find_live( 0, $session_key );
			if ( $cart ) {
				return $cart;
			}
		}

		// 3. User ID.
		$user_id = $order->get_customer_id();
		if ( $user_id ) {
			$cart = cr_carts()->find_live( (int) $user_id, '' );
			if ( $cart ) {
				return $cart;
			}
		}

		// 4. Most recent abandoned/active cart with the same email.
		$email = $order->get_billing_email();
		if ( $email ) {
			return cr_carts()->get_latest_by_email( $email );
		}

		return null;
	}

	/**
	 * Settle other pending carts for the same email so they're not chased.
	 *
	 * @param string $email    Email.
	 * @param int    $keep_id  Cart ID already handled.
	 * @return void
	 */
	private function settle_other_carts( $email, $keep_id ) {
		if ( ! $email ) {
			return;
		}
		global $wpdb;
		$table = cr_carts()->table();
		$ids   = $wpdb->get_col( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE email = %s AND id != %d AND status IN ('active','abandoned')",
				$email,
				(int) $keep_id
			)
		);
		$log_repo = new EmailLogRepository();
		foreach ( $ids as $id ) {
			cr_carts()->set_status( (int) $id, 'completed' );
			$log_repo->cancel_scheduled_for_cart( (int) $id, 'other_cart_purchased' );
		}
	}
}
