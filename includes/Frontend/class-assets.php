<?php
/**
 * Frontend asset enqueue for capture and exit intent.
 *
 * @package CartRescue
 */

namespace CartRescue\Frontend;

use CartRescue\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues capture.js / exit-intent.js only where needed.
 */
class Assets {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Conditionally enqueue frontend scripts.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}

		$cart_has_items = WC()->cart && ! WC()->cart->is_empty();

		$on_checkout = ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() );

		if ( $on_checkout && $cart_has_items ) {
			wp_enqueue_script(
				'cr-capture',
				CR_URL . 'assets/js/capture.js',
				array(),
				CR_VERSION,
				true
			);
			wp_localize_script( 'cr-capture', 'crCapture', $this->config() );
		}

		// Exit intent — any page with a non-empty cart, if enabled.
		if ( Settings::is( 'exit_intent_on' ) && $cart_has_items && ! is_checkout() ) {
			wp_enqueue_style( 'cr-frontend', CR_URL . 'assets/css/frontend.css', array(), CR_VERSION );
			wp_enqueue_script(
				'cr-exit-intent',
				CR_URL . 'assets/js/exit-intent.js',
				array(),
				CR_VERSION,
				true
			);
			wp_localize_script(
				'cr-exit-intent',
				'crExitIntent',
				array_merge(
					$this->config(),
					array(
						'heading'   => Settings::get( 'exit_intent_heading' ),
						'body'      => Settings::get( 'exit_intent_body' ),
						'frequency' => (int) Settings::get( 'exit_intent_frequency', 24 ),
					)
				)
			);
		}
	}

	/**
	 * Shared JS config with the AJAX URL and nonce.
	 *
	 * @return array
	 */
	private function config() {
		return array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'cr_capture' ),
		);
	}
}
