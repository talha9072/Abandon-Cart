<?php
/**
 * Centralised settings access with defaults.
 *
 * @package CartRescue
 */

namespace CartRescue;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the single `cr_settings` option.
 */
class Settings {

	/**
	 * Runtime cache of the merged settings array.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default settings values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// General.
			'cutoff_minutes'          => 60,
			'lost_after_days'         => 30,
			'capture_guests'          => 'yes',
			'exclude_roles'           => array( 'administrator', 'shop_manager' ),
			'exclude_admins'          => 'yes',
			'email_blocklist'         => '',
			'domain_blocklist'        => self::default_disposable_domains(),
			'ip_blocklist'            => '',
			'excluded_countries'      => array(),
			'min_cart_total_global'   => 0,
			'skip_free_carts'         => 'no',
			'restore_redirect'        => 'checkout',
			'recovery_expiry_days'    => 30,
			'default_first_name'      => __( 'there', 'cart-rescue' ),

			// Bot filtering.
			'bot_mode'                => 'strict',
			'bot_min_seconds'        => 1.5,
			'bot_max_per_ip_hour'     => 5,
			'bot_user_agents'         => "bot\ncrawl\nspider\nslurp\ncurl\nwget\npython-requests\nheadless\nphantomjs",

			// Emails.
			'from_name'               => get_bloginfo( 'name' ),
			'from_address'            => get_option( 'admin_email' ),
			'reply_to'                => '',
			'logo_url'                => '',
			'brand_color'             => '#2563eb',
			'footer_text'             => '',
			'include_plain_text'      => 'yes',
			'daily_send_cap'          => 0,
			'test_email'              => get_option( 'admin_email' ),

			// Coupons.
			'coupon_prefix'           => 'SAVE',
			'coupon_individual_use'   => 'yes',
			'coupon_restrict_email'   => 'yes',
			'coupon_auto_delete'      => 'yes',

			// Tracking.
			'track_opens'             => 'yes',
			'track_clicks'            => 'yes',
			'store_ip'                => 'no',

			// Privacy.
			'consent_show'            => 'no',
			'consent_label'          => __( 'Email me about my cart if I do not complete checkout.', 'cart-rescue' ),
			'consent_required'        => 'no',
			'consent_checked'         => 'no',
			'retention_days'          => 90,

			// Admin notifications.
			'admin_notify_abandon'    => 'no',
			'admin_notify_recover'    => 'no',
			'admin_notify_recipients' => get_option( 'admin_email' ),
			'admin_notify_digest'     => 'daily',

			// Webhooks.
			'webhook_abandoned_url'   => '',
			'webhook_abandoned_on'    => 'no',
			'webhook_recovered_url'   => '',
			'webhook_recovered_on'    => 'no',

			// Exit intent.
			'exit_intent_on'          => 'no',
			'exit_intent_heading'     => __( 'Wait! Your cart is about to expire', 'cart-rescue' ),
			'exit_intent_body'        => __( 'Leave your email and we will save your cart for you.', 'cart-rescue' ),
			'exit_intent_frequency'   => 24,

			// Add-to-cart capture.
			'atc_capture_logged_in'   => 'yes',

			// Advanced.
			'debug_logging'           => 'no',
			'delete_on_uninstall'     => 'no',
		);
	}

	/**
	 * Get the full merged settings array.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved = get_option( 'cr_settings', array() );
			if ( ! is_array( $saved ) ) {
				$saved = array();
			}
			self::$cache = wp_parse_args( $saved, self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback if the key is missing.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * True when a yes/no setting is enabled.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	public static function is( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * Persist a settings array (merged over current) and bust cache.
	 *
	 * @param array $values Values to save.
	 * @return void
	 */
	public static function update( array $values ) {
		$current = self::all();
		$merged  = array_merge( $current, $values );
		update_option( 'cr_settings', $merged );
		self::$cache = null;
	}

	/**
	 * Flush the runtime cache.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * A small default list of disposable email domains.
	 *
	 * @return string Newline-delimited list.
	 */
	public static function default_disposable_domains() {
		$domains = array(
			'mailinator.com', 'example.com', 'example.org', 'example.net', 'test.com',
			'guerrillamail.com', 'guerrillamail.net', 'sharklasers.com', 'grr.la',
			'10minutemail.com', 'tempmail.com', 'temp-mail.org', 'throwawaymail.com',
			'yopmail.com', 'trashmail.com', 'getnada.com', 'maildrop.cc', 'dispostable.com',
			'fakeinbox.com', 'mailnesia.com', 'mytemp.email', 'spam4.me', 'moakt.com',
			'emailondeck.com', 'mohmal.com', 'inboxbear.com', 'tempinbox.com',
			'mailcatch.com', 'burnermail.io', 'mail-temp.com',
		);
		return implode( "\n", $domains );
	}
}
