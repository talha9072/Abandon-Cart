<?php
/**
 * GDPR consent checkbox on checkout.
 *
 * @package CartRescue
 */

namespace CartRescue\Frontend;

use CartRescue\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders and records the marketing-consent checkbox.
 */
class ConsentField {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! Settings::is( 'consent_show' ) ) {
			return;
		}
		add_action( 'woocommerce_review_order_before_submit', array( $this, 'render' ) );
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'capture_from_post' ) );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'store_on_order' ), 10, 2 );
	}

	/**
	 * Render the checkbox.
	 *
	 * @return void
	 */
	public function render() {
		$checked = Settings::is( 'consent_checked' );
		woocommerce_form_field(
			'cr_consent',
			array(
				'type'    => 'checkbox',
				'class'   => array( 'cr-consent-field' ),
				'label'   => Settings::get( 'consent_label' ),
				'required' => Settings::is( 'consent_required' ),
			),
			$checked ? 1 : ''
		);
	}

	/**
	 * Persist consent into the WC session on order review updates.
	 *
	 * @param string $posted Serialized posted data.
	 * @return void
	 */
	public function capture_from_post( $posted ) {
		parse_str( (string) $posted, $data );
		$consent = ! empty( $data['cr_consent'] );
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'cr_consent', $consent ? 1 : 0 );
		}
	}

	/**
	 * Store consent flag on the order and captured row.
	 *
	 * @param \WC_Order $order Order.
	 * @param array     $data  Checkout data.
	 * @return void
	 */
	public function store_on_order( $order, $data ) {
		$consent = ! empty( $_POST['cr_consent'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$order->update_meta_data( '_cr_consent', $consent ? 'yes' : 'no' );
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'cr_consent', $consent ? 1 : 0 );
		}
	}
}
