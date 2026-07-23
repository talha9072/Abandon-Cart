<?php
/**
 * Email capture AJAX endpoint (classic checkout + exit intent + generic).
 *
 * @package CartRescue
 */

namespace CartRescue\Frontend;

use CartRescue\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the cr_capture AJAX action and add-to-cart capture.
 */
class Capture {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_ajax_cr_capture', array( $this, 'handle' ) );
		add_action( 'wp_ajax_nopriv_cr_capture', array( $this, 'handle' ) );

		// Add-to-cart capture for logged-in users.
		add_action( 'woocommerce_add_to_cart', array( $this, 'maybe_capture_on_add' ), 20 );
	}

	/**
	 * AJAX handler for cr_capture.
	 *
	 * @return void
	 */
	public function handle() {
		// 1. Nonce — fail silently with 403.
		if ( ! check_ajax_referer( 'cr_capture', 'nonce', false ) ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}

		// 2. Rate limit per IP.
		if ( $this->rate_limited() ) {
			wp_send_json_success(); // Silent success, write nothing.
		}

		// 3. Sanitize email.
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			wp_send_json_success();
		}

		$fields = $this->read_fields();

		$this->capture(
			$email,
			$fields,
			array(
				'source'     => isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : 'classic',
				'interacted' => ! empty( $_POST['interacted'] ),
				'honeypot'   => isset( $_POST['cr_hp'] ) ? sanitize_text_field( wp_unslash( $_POST['cr_hp'] ) ) : '',
				'time'       => isset( $_POST['t'] ) ? (float) $_POST['t'] : 0,
			)
		);

		wp_send_json_success();
	}

	/**
	 * Capture for a logged-in user on add-to-cart.
	 *
	 * @return void
	 */
	public function maybe_capture_on_add() {
		if ( ! Settings::is( 'atc_capture_logged_in' ) || ! is_user_logged_in() ) {
			return;
		}
		$user  = wp_get_current_user();
		$email = sanitize_email( $user->user_email );
		if ( ! is_email( $email ) ) {
			return;
		}
		$this->capture(
			$email,
			array(
				'first_name' => get_user_meta( $user->ID, 'billing_first_name', true ) ?: $user->first_name,
				'last_name'  => get_user_meta( $user->ID, 'billing_last_name', true ) ?: $user->last_name,
			),
			array(
				'source'     => 'add_to_cart',
				'interacted' => true,
			)
		);
	}

	/**
	 * Core capture routine shared by all entry points.
	 *
	 * @param string $email   Email.
	 * @param array  $fields  Billing fields.
	 * @param array  $meta    Meta: source, interacted, honeypot, time.
	 * @return int Cart row ID or 0.
	 */
	public function capture( $email, array $fields, array $meta = array() ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return 0;
		}

		$exclusions = new Exclusions();
		$country    = $exclusions->resolve_country();
		$ip         = cr_get_ip();
		$total      = (float) WC()->cart->get_total( 'edit' );

		$context = array(
			'ip'           => $ip,
			'country'      => $country,
			'cart_total'   => $total,
			'only_virtual' => $this->cart_only_virtual(),
		);

		// Exclusion rules — write nothing.
		if ( ! $exclusions->should_capture( $email, $context ) ) {
			return 0;
		}

		// Consent gate.
		if ( Settings::is( 'consent_show' ) && Settings::is( 'consent_required' ) ) {
			$consent = ! empty( $meta['consent'] ) || $this->session_consent();
			if ( ! $consent ) {
				return 0;
			}
		}

		// Bot filtering.
		$bot     = new BotFilter();
		$signals = array(
			'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'referer'    => wp_get_referer(),
			'interacted' => ! empty( $meta['interacted'] ),
			'time_on_page' => isset( $meta['time'] ) ? (float) $meta['time'] : 0,
			'honeypot'   => isset( $meta['honeypot'] ) ? $meta['honeypot'] : '',
			'ip'         => $ip,
			'has_email'  => true,
		);
		$result   = $bot->score( $signals );
		$is_bot   = $bot->is_bot( $result['score'] );
		$mode     = $bot->mode();

		if ( $is_bot && 'strict' === $mode ) {
			return 0; // Silently discard.
		}

		$snapshot = CartSnapshot::build();
		$repo     = cr_carts();

		$user_id     = get_current_user_id();
		$session_key = $user_id ? '' : cr_session_key( true );

		$row = array(
			'email'           => $email,
			'first_name'      => isset( $fields['first_name'] ) ? $fields['first_name'] : '',
			'last_name'       => isset( $fields['last_name'] ) ? $fields['last_name'] : '',
			'phone'           => isset( $fields['phone'] ) ? $fields['phone'] : '',
			'cart_contents'   => wp_json_encode( $snapshot ),
			'cart_item_count' => WC()->cart->get_cart_contents_count(),
			'cart_total'      => $total,
			'currency'        => get_woocommerce_currency(),
			'applied_coupons' => wp_json_encode( WC()->cart->get_applied_coupons() ),
			'billing_fields'  => wp_json_encode( $fields ),
			'user_id'         => $user_id,
			'session_key'     => $session_key,
			'language'        => get_locale(),
			'ip_address'      => Settings::is( 'store_ip' ) ? $ip : '',
			'source'          => isset( $meta['source'] ) ? $meta['source'] : 'classic',
			'consent'         => ! empty( $meta['consent'] ) ? 1 : 0,
			'bot_score'       => (int) $result['score'],
			'bot_reasons'     => implode( ',', $result['reasons'] ),
		);

		// Flag mode: persist as ignored.
		if ( $is_bot && 'flag' === $mode ) {
			$row['status'] = 'ignored';
		}

		$existing = $repo->find_live( $user_id, $session_key );
		if ( $existing ) {
			$repo->update( $existing->id, $row );
			$cart_id = (int) $existing->id;
			do_action( 'cr_cart_updated', $cart_id, $row );
		} else {
			$cart_id = $repo->create( $row );
			if ( $cart_id ) {
				do_action( 'cr_cart_captured', $cart_id, $row );
			}
		}

		return $cart_id;
	}

	/**
	 * Read + sanitize the posted billing fields.
	 *
	 * @return array
	 */
	private function read_fields() {
		$raw = isset( $_POST['fields'] ) ? wp_unslash( $_POST['fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out     = array();
		$allowed = array( 'first_name', 'last_name', 'phone', 'country', 'postcode', 'city', 'state', 'address_1', 'address_2', 'company' );
		foreach ( $allowed as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( $raw[ $key ] );
			}
		}
		return $out;
	}

	/**
	 * Simple per-IP rate limit: 30 requests/minute.
	 *
	 * @return bool
	 */
	private function rate_limited() {
		$ip = cr_get_ip();
		if ( '' === $ip ) {
			return false;
		}
		$key   = 'cr_cap_rl_' . md5( $ip );
		$count = (int) get_transient( $key );
		$count++;
		set_transient( $key, $count, MINUTE_IN_SECONDS );
		return $count > 30;
	}

	/**
	 * Whether the cart contains only virtual/free products.
	 *
	 * @return bool
	 */
	private function cart_only_virtual() {
		if ( ! WC()->cart ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			$product = $item['data'] ?? null;
			if ( $product instanceof \WC_Product && ! $product->is_virtual() && $product->get_price() > 0 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether consent was recorded in the WC session.
	 *
	 * @return bool
	 */
	private function session_consent() {
		if ( function_exists( 'WC' ) && WC()->session ) {
			return (bool) WC()->session->get( 'cr_consent', false );
		}
		return false;
	}
}
