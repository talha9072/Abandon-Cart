<?php
/**
 * Exclusion rules: who should never be captured or emailed.
 *
 * @package CartRescue
 */

namespace CartRescue\Frontend;

use CartRescue\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates capture/send exclusion rules.
 */
class Exclusions {

	/**
	 * Should this email + cart be captured?
	 *
	 * @param string $email   Email (may be empty at snapshot-only stage).
	 * @param array  $context Context: ip, country, cart_total, only_virtual.
	 * @return bool True to capture, false to skip.
	 */
	public function should_capture( $email, array $context = array() ) {
		$allow = true;

		if ( $email && $this->email_blocked( $email ) ) {
			$allow = false;
		}
		if ( $allow && $email && $this->domain_blocked( $email ) ) {
			$allow = false;
		}
		if ( $allow && ! empty( $context['ip'] ) && $this->ip_blocked( $context['ip'] ) ) {
			$allow = false;
		}
		if ( $allow && ! empty( $context['country'] ) && $this->country_blocked( $context['country'] ) ) {
			$allow = false;
		}
		if ( $allow && $this->role_blocked() ) {
			$allow = false;
		}
		if ( $allow && Settings::is( 'exclude_admins' ) && current_user_can( 'manage_woocommerce' ) ) {
			$allow = false;
		}
		if ( $allow && isset( $context['cart_total'] ) ) {
			$min = (float) Settings::get( 'min_cart_total_global', 0 );
			if ( $min > 0 && (float) $context['cart_total'] < $min ) {
				$allow = false;
			}
		}
		if ( $allow && ! empty( $context['only_virtual'] ) && Settings::is( 'skip_free_carts' ) ) {
			$allow = false;
		}

		/**
		 * Final say on whether to capture.
		 *
		 * @param bool   $allow   Current decision.
		 * @param string $email   Email.
		 * @param array  $context Context.
		 */
		return (bool) apply_filters( 'cr_should_capture', $allow, $email, $context );
	}

	/**
	 * Email exact / wildcard blocklist.
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	public function email_blocked( $email ) {
		$email = strtolower( trim( $email ) );
		$list  = $this->lines( Settings::get( 'email_blocklist', '' ) );
		foreach ( $list as $entry ) {
			$entry = strtolower( $entry );
			if ( $entry === $email ) {
				return true;
			}
			if ( false !== strpos( $entry, '*' ) ) {
				$pattern = '/^' . str_replace( '\*', '.*', preg_quote( $entry, '/' ) ) . '$/i';
				if ( preg_match( $pattern, $email ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Disposable / blocked domain check.
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	public function domain_blocked( $email ) {
		$parts = explode( '@', strtolower( trim( $email ) ) );
		if ( count( $parts ) !== 2 ) {
			return false;
		}
		$domain = $parts[1];
		$list   = array_map( 'strtolower', $this->lines( Settings::get( 'domain_blocklist', '' ) ) );
		return in_array( $domain, $list, true );
	}

	/**
	 * IP blocklist: single IPs, CIDR, and wildcards, IPv4 + IPv6.
	 *
	 * @param string $ip IP address.
	 * @return bool
	 */
	public function ip_blocked( $ip ) {
		$list = $this->lines( Settings::get( 'ip_blocklist', '' ) );
		foreach ( $list as $entry ) {
			if ( $this->ip_matches( $ip, $entry ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an IP matches a rule (exact, CIDR, or wildcard).
	 *
	 * @param string $ip   IP.
	 * @param string $rule Rule.
	 * @return bool
	 */
	private function ip_matches( $ip, $rule ) {
		$rule = trim( $rule );
		if ( '' === $rule ) {
			return false;
		}
		if ( $ip === $rule ) {
			return true;
		}
		// Wildcard e.g. 203.0.113.*
		if ( false !== strpos( $rule, '*' ) ) {
			$pattern = '/^' . str_replace( '\*', '[0-9a-fA-F:]+', preg_quote( $rule, '/' ) ) . '$/';
			return (bool) preg_match( $pattern, $ip );
		}
		// CIDR.
		if ( false !== strpos( $rule, '/' ) ) {
			return $this->cidr_match( $ip, $rule );
		}
		return false;
	}

	/**
	 * CIDR match for IPv4 and IPv6.
	 *
	 * @param string $ip   IP.
	 * @param string $cidr CIDR range.
	 * @return bool
	 */
	private function cidr_match( $ip, $cidr ) {
		list( $subnet, $bits ) = array_pad( explode( '/', $cidr, 2 ), 2, null );
		$bits = (int) $bits;

		$ip_bin     = @inet_pton( $ip );
		$subnet_bin = @inet_pton( $subnet );
		if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}

		$bytes = intdiv( $bits, 8 );
		$rem   = $bits % 8;

		if ( $bytes > 0 && substr( $ip_bin, 0, $bytes ) !== substr( $subnet_bin, 0, $bytes ) ) {
			return false;
		}
		if ( $rem > 0 ) {
			$mask     = chr( 0xff << ( 8 - $rem ) & 0xff );
			$ip_byte  = isset( $ip_bin[ $bytes ] ) ? ord( $ip_bin[ $bytes ] ) : 0;
			$sub_byte = isset( $subnet_bin[ $bytes ] ) ? ord( $subnet_bin[ $bytes ] ) : 0;
			if ( ( $ip_byte & ord( $mask ) ) !== ( $sub_byte & ord( $mask ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Country exclusion (no external HTTP).
	 *
	 * @param string $country ISO-2 country code.
	 * @return bool
	 */
	public function country_blocked( $country ) {
		$excluded = (array) Settings::get( 'excluded_countries', array() );
		return in_array( strtoupper( $country ), array_map( 'strtoupper', $excluded ), true );
	}

	/**
	 * Whether the current user's role is excluded.
	 *
	 * @return bool
	 */
	public function role_blocked() {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$user  = wp_get_current_user();
		$roles = (array) $user->roles;
		$block = (array) Settings::get( 'exclude_roles', array() );
		return (bool) array_intersect( $roles, $block );
	}

	/**
	 * Resolve the current customer's country without external calls.
	 *
	 * @return string ISO-2 or ''.
	 */
	public function resolve_country() {
		if ( function_exists( 'WC' ) && WC()->customer ) {
			$c = WC()->customer->get_billing_country();
			if ( $c ) {
				return $c;
			}
		}
		if ( class_exists( '\WC_Geolocation' ) ) {
			$geo = \WC_Geolocation::geolocate_ip( cr_get_ip(), true, false );
			if ( ! empty( $geo['country'] ) ) {
				return $geo['country'];
			}
		}
		return '';
	}

	/**
	 * Split a textarea setting into trimmed non-empty lines.
	 *
	 * @param string $text Raw text.
	 * @return string[]
	 */
	private function lines( $text ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $text );
		$lines = array_map( 'trim', $lines );
		return array_filter( $lines, 'strlen' );
	}
}
