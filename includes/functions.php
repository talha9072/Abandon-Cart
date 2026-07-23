<?php
/**
 * Small global helper functions. All prefixed cr_.
 *
 * @package CartRescue
 */

defined( 'ABSPATH' ) || exit;

use CartRescue\Settings;
use CartRescue\Data\CartRepository;

/**
 * Generate a URL-safe hex token (32 chars from 16 random bytes).
 *
 * @return string
 */
function cr_generate_token() {
	return bin2hex( random_bytes( 16 ) );
}

/**
 * Table name helper.
 *
 * @param string $name Bare table name (e.g. "carts").
 * @return string
 */
function cr_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'cr_' . $name;
}

/**
 * Read a setting.
 *
 * @param string $key     Key.
 * @param mixed  $default Fallback.
 * @return mixed
 */
function cr_get_setting( $key, $default = null ) {
	return Settings::get( $key, $default );
}

/**
 * The current visitor IP address, from proxy-aware but validated headers.
 *
 * @return string
 */
function cr_get_ip() {
	$ip = '';
	if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
		$ip = filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP );
	}
	return $ip ? $ip : '';
}

/**
 * Get or create the first-party session key cookie value for guests.
 *
 * @param bool $create Whether to create + set the cookie when missing.
 * @return string Session key, or '' when none and $create is false.
 */
function cr_session_key( $create = false ) {
	// Prefer the WooCommerce session cookie hash when available.
	if ( isset( $_COOKIE['cr_sk'] ) ) {
		$key = sanitize_text_field( wp_unslash( $_COOKIE['cr_sk'] ) );
		if ( preg_match( '/^[A-Za-z0-9]{16,64}$/', $key ) ) {
			return $key;
		}
	}

	if ( ! $create ) {
		return '';
	}

	$key = wp_generate_password( 32, false );
	$secure = is_ssl();
	// Set cookie for 30 days, SameSite=Lax.
	if ( ! headers_sent() ) {
		setcookie(
			'cr_sk',
			$key,
			array(
				'expires'  => time() + 30 * DAY_IN_SECONDS,
				'path'     => defined( 'COOKIEPATH' ) ? COOKIEPATH : '/',
				'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
				'secure'   => $secure,
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
	$_COOKIE['cr_sk'] = $key;
	return $key;
}

/**
 * Format a money amount using WooCommerce with a given currency.
 *
 * @param float|string $amount   Amount.
 * @param string       $currency Currency code.
 * @return string HTML.
 */
function cr_price( $amount, $currency = '' ) {
	$args = array();
	if ( $currency ) {
		$args['currency'] = $currency;
	}
	return function_exists( 'wc_price' ) ? wc_price( (float) $amount, $args ) : number_format_i18n( (float) $amount, 2 );
}

/**
 * The cart repository (shared instance).
 *
 * @return CartRepository
 */
function cr_carts() {
	static $repo = null;
	if ( null === $repo ) {
		$repo = new CartRepository();
	}
	return $repo;
}

/**
 * Is the Pro tier active? Free build: always false, filterable.
 *
 * @return bool
 */
function cr_is_pro() {
	return (bool) apply_filters( 'cr_is_pro', false );
}
