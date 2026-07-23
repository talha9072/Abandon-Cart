<?php
/**
 * Generates per-recipient WooCommerce coupons for reminder emails.
 *
 * @package CartRescue
 */

namespace CartRescue\Emails;

use CartRescue\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and cleans up generated shop coupons.
 */
class CouponGenerator {

	/**
	 * Generate a coupon for a template + cart. Returns the code or ''.
	 *
	 * @param object $template Template row.
	 * @param object $cart     Cart row.
	 * @return string Coupon code.
	 */
	public function generate( $template, $cart ) {
		if ( ! class_exists( '\WC_Coupon' ) ) {
			return '';
		}

		$prefix = strtoupper( preg_replace( '/[^A-Z0-9]/i', '', (string) Settings::get( 'coupon_prefix', 'SAVE' ) ) );
		$code   = $prefix . strtoupper( wp_generate_password( 6, false, false ) );

		$coupon = new \WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( $template->discount_type );
		$coupon->set_amount( (float) $template->discount_amount );
		$coupon->set_usage_limit( 1 );
		$coupon->set_usage_limit_per_user( 1 );
		$coupon->set_individual_use( Settings::is( 'coupon_individual_use' ) );

		if ( Settings::is( 'coupon_restrict_email' ) && $cart->email ) {
			$coupon->set_email_restrictions( array( $cart->email ) );
		}
		if ( ! empty( $template->free_shipping ) ) {
			$coupon->set_free_shipping( true );
		}
		$expiry_days = (int) $template->coupon_expiry_days;
		if ( $expiry_days > 0 ) {
			$coupon->set_date_expires( time() + $expiry_days * DAY_IN_SECONDS );
		}

		/**
		 * Filter the generated coupon args (as a WC_Coupon before save).
		 *
		 * @param \WC_Coupon $coupon   Coupon.
		 * @param object     $cart     Cart.
		 * @param object     $template Template.
		 */
		$coupon = apply_filters( 'cr_generated_coupon_args', $coupon, $cart, $template );

		$id = $coupon->save();
		if ( ! $id ) {
			return '';
		}

		$coupon->update_meta_data( '_cr_generated', 'yes' );
		$coupon->update_meta_data( '_cr_cart_id', (int) $cart->id );
		$coupon->save();

		return $code;
	}

	/**
	 * Resolve the coupon code for a template (existing/generate/none).
	 *
	 * @param object $template Template row.
	 * @param object $cart     Cart row.
	 * @return string
	 */
	public function resolve( $template, $cart ) {
		switch ( $template->coupon_mode ) {
			case 'existing':
				return $template->coupon_code;
			case 'generate':
				return $this->generate( $template, $cart );
			default:
				return '';
		}
	}

	/**
	 * Delete generated coupons expired > 30 days ago and never used.
	 *
	 * @return int Deleted count.
	 */
	public function cleanup_expired() {
		if ( ! Settings::is( 'coupon_auto_delete' ) ) {
			return 0;
		}
		$cutoff = time() - 30 * DAY_IN_SECONDS;

		$query = new \WP_Query(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'   => '_cr_generated',
						'value' => 'yes',
					),
				),
			)
		);

		$deleted = 0;
		foreach ( $query->posts as $coupon_id ) {
			$coupon = new \WC_Coupon( $coupon_id );
			$expiry = $coupon->get_date_expires();
			if ( $expiry && $expiry->getTimestamp() < $cutoff && 0 === $coupon->get_usage_count() ) {
				wp_delete_post( $coupon_id, true );
				$deleted++;
			}
		}
		return $deleted;
	}
}
