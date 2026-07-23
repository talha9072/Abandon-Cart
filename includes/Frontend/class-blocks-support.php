<?php
/**
 * Blocks (Store API) checkout capture support.
 *
 * @package CartRescue
 */

namespace CartRescue\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Loads capture-blocks.js on block checkout and adds a server-side safety net.
 */
class BlocksSupport {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'server_capture' ), 10, 2 );
	}

	/**
	 * Enqueue the block-checkout capture script.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( ! $this->is_block_checkout() ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}

		wp_enqueue_script(
			'cr-capture-blocks',
			CR_URL . 'assets/js/capture-blocks.js',
			array( 'wp-data' ),
			CR_VERSION,
			true
		);
		wp_localize_script(
			'cr-capture-blocks',
			'crCapture',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cr_capture' ),
			)
		);
	}

	/**
	 * Server-side capture when the Store API builds the order.
	 *
	 * @param \WC_Order        $order   Order object.
	 * @param \WP_REST_Request $request Request.
	 * @return void
	 */
	public function server_capture( $order, $request ) {
		$email = $order->get_billing_email();
		if ( ! $email || ! is_email( $email ) ) {
			return;
		}
		$capture = new Capture();
		$capture->capture(
			sanitize_email( $email ),
			array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
				'phone'      => $order->get_billing_phone(),
				'country'    => $order->get_billing_country(),
				'postcode'   => $order->get_billing_postcode(),
				'city'       => $order->get_billing_city(),
				'state'      => $order->get_billing_state(),
				'address_1'  => $order->get_billing_address_1(),
				'address_2'  => $order->get_billing_address_2(),
			),
			array(
				'source'     => 'blocks',
				'interacted' => true,
			)
		);
	}

	/**
	 * Detect block checkout.
	 *
	 * @return bool
	 */
	private function is_block_checkout() {
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			$post = get_post( wc_get_page_id( 'checkout' ) );
			if ( $post && function_exists( 'has_block' ) && has_block( 'woocommerce/checkout', $post ) ) {
				return true;
			}
			// Fallback: treat as block-capable checkout.
			return true;
		}
		return false;
	}
}
