<?php
/**
 * Declarative settings schema: tabs -> fields.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Provides the field definitions for the settings page.
 */
class SettingsFields {

	/**
	 * The full schema.
	 *
	 * @return array
	 */
	public static function schema() {
		return array(
			'general'  => array(
				'label'  => __( 'General', 'cart-rescue' ),
				'fields' => array(
					'cutoff_minutes'        => array( 'type' => 'number', 'label' => __( 'Abandonment cutoff (minutes)', 'cart-rescue' ), 'min' => 1, 'max' => 1440, 'desc' => __( 'Idle time before a cart is considered abandoned (1–1440). 15+ recommended for live stores; use a low value for testing.', 'cart-rescue' ) ),
					'lost_after_days'       => array( 'type' => 'number', 'label' => __( 'Mark lost after (days)', 'cart-rescue' ), 'min' => 1 ),
					'capture_guests'        => array( 'type' => 'checkbox', 'label' => __( 'Capture guest carts', 'cart-rescue' ) ),
					'exclude_admins'        => array( 'type' => 'checkbox', 'label' => __( 'Exclude admins & shop managers', 'cart-rescue' ) ),
					'exclude_roles'         => array( 'type' => 'roles', 'label' => __( 'Excluded roles', 'cart-rescue' ) ),
					'email_blocklist'       => array( 'type' => 'textarea', 'label' => __( 'Email blocklist', 'cart-rescue' ), 'desc' => __( 'One per line. Supports *@domain.com wildcards.', 'cart-rescue' ) ),
					'domain_blocklist'      => array( 'type' => 'textarea', 'label' => __( 'Disposable domain blocklist', 'cart-rescue' ), 'desc' => __( 'One domain per line.', 'cart-rescue' ) ),
					'ip_blocklist'          => array( 'type' => 'textarea', 'label' => __( 'IP blocklist', 'cart-rescue' ), 'desc' => __( 'Single IPs, CIDR (203.0.113.0/24), or wildcards (203.0.113.*). IPv4 & IPv6.', 'cart-rescue' ) ),
					'min_cart_total_global' => array( 'type' => 'number', 'label' => __( 'Minimum cart total', 'cart-rescue' ), 'min' => 0, 'step' => '0.01', 'desc' => __( '0 = off.', 'cart-rescue' ) ),
					'skip_free_carts'       => array( 'type' => 'checkbox', 'label' => __( 'Skip carts with only free/virtual products', 'cart-rescue' ) ),
					'restore_redirect'      => array( 'type' => 'select', 'label' => __( 'Recovery link redirects to', 'cart-rescue' ), 'options' => array( 'checkout' => __( 'Checkout', 'cart-rescue' ), 'cart' => __( 'Cart', 'cart-rescue' ) ) ),
					'recovery_expiry_days'  => array( 'type' => 'number', 'label' => __( 'Recovery link expiry (days)', 'cart-rescue' ), 'min' => 0 ),
				),
			),
			'bot'      => array(
				'label'  => __( 'Bot Filtering', 'cart-rescue' ),
				'fields' => array(
					'bot_mode'          => array( 'type' => 'select', 'label' => __( 'Mode', 'cart-rescue' ), 'options' => array( 'strict' => __( 'Strict (discard bots)', 'cart-rescue' ), 'flag' => __( 'Flag (keep as Filtered)', 'cart-rescue' ), 'off' => __( 'Off (debug only)', 'cart-rescue' ) ), 'desc' => __( 'Strict is recommended and stops fake carts inflating your numbers.', 'cart-rescue' ) ),
					'bot_min_seconds'   => array( 'type' => 'number', 'label' => __( 'Minimum seconds on page', 'cart-rescue' ), 'min' => 0, 'step' => '0.1' ),
					'bot_max_per_ip_hour' => array( 'type' => 'number', 'label' => __( 'Max carts per IP per hour', 'cart-rescue' ), 'min' => 0 ),
					'bot_user_agents'   => array( 'type' => 'textarea', 'label' => __( 'Bot user-agent signatures', 'cart-rescue' ), 'desc' => __( 'One per line, matched as substrings.', 'cart-rescue' ) ),
				),
			),
			'emails'   => array(
				'label'  => __( 'Emails', 'cart-rescue' ),
				'fields' => array(
					'from_name'          => array( 'type' => 'text', 'label' => __( 'From name', 'cart-rescue' ) ),
					'from_address'       => array( 'type' => 'text', 'label' => __( 'From address', 'cart-rescue' ) ),
					'reply_to'           => array( 'type' => 'text', 'label' => __( 'Reply-to', 'cart-rescue' ) ),
					'logo_url'           => array( 'type' => 'media', 'label' => __( 'Logo URL', 'cart-rescue' ) ),
					'brand_color'        => array( 'type' => 'color', 'label' => __( 'Brand color', 'cart-rescue' ) ),
					'footer_text'        => array( 'type' => 'textarea', 'label' => __( 'Footer text', 'cart-rescue' ) ),
					'include_plain_text' => array( 'type' => 'checkbox', 'label' => __( 'Include plain-text part', 'cart-rescue' ) ),
					'daily_send_cap'     => array( 'type' => 'number', 'label' => __( 'Daily send cap', 'cart-rescue' ), 'min' => 0, 'desc' => __( '0 = unlimited.', 'cart-rescue' ) ),
					'test_email'         => array( 'type' => 'text', 'label' => __( 'Test email address', 'cart-rescue' ) ),
				),
			),
			'coupons'  => array(
				'label'  => __( 'Coupons', 'cart-rescue' ),
				'fields' => array(
					'coupon_prefix'         => array( 'type' => 'text', 'label' => __( 'Code prefix', 'cart-rescue' ) ),
					'coupon_individual_use' => array( 'type' => 'checkbox', 'label' => __( 'Individual use only', 'cart-rescue' ) ),
					'coupon_restrict_email' => array( 'type' => 'checkbox', 'label' => __( 'Restrict to recipient email', 'cart-rescue' ) ),
					'coupon_auto_delete'    => array( 'type' => 'checkbox', 'label' => __( 'Auto-delete expired unused coupons', 'cart-rescue' ) ),
				),
			),
			'tracking' => array(
				'label'  => __( 'Tracking', 'cart-rescue' ),
				'fields' => array(
					'track_opens'  => array( 'type' => 'checkbox', 'label' => __( 'Enable open tracking', 'cart-rescue' ) ),
					'track_clicks' => array( 'type' => 'checkbox', 'label' => __( 'Enable click tracking', 'cart-rescue' ) ),
					'store_ip'     => array( 'type' => 'checkbox', 'label' => __( 'Store IP addresses', 'cart-rescue' ) ),
				),
			),
			'privacy'  => array(
				'label'  => __( 'Privacy', 'cart-rescue' ),
				'fields' => array(
					'consent_show'     => array( 'type' => 'checkbox', 'label' => __( 'Show consent checkbox on checkout', 'cart-rescue' ) ),
					'consent_label'    => array( 'type' => 'text', 'label' => __( 'Consent label', 'cart-rescue' ) ),
					'consent_required' => array( 'type' => 'checkbox', 'label' => __( 'Consent required to capture', 'cart-rescue' ) ),
					'consent_checked'  => array( 'type' => 'checkbox', 'label' => __( 'Checked by default', 'cart-rescue' ) ),
					'retention_days'   => array( 'type' => 'number', 'label' => __( 'Data retention (days)', 'cart-rescue' ), 'min' => 0, 'desc' => __( 'Auto-delete lost/completed carts after N days. 0 = keep forever.', 'cart-rescue' ) ),
				),
			),
			'notify'   => array(
				'label'  => __( 'Notifications', 'cart-rescue' ),
				'fields' => array(
					'admin_notify_abandon'    => array( 'type' => 'checkbox', 'label' => __( 'Email admin on abandonment', 'cart-rescue' ) ),
					'admin_notify_recover'    => array( 'type' => 'checkbox', 'label' => __( 'Email admin on recovery', 'cart-rescue' ) ),
					'admin_notify_recipients' => array( 'type' => 'text', 'label' => __( 'Recipients (comma-separated)', 'cart-rescue' ) ),
					'admin_notify_digest'     => array( 'type' => 'select', 'label' => __( 'Delivery', 'cart-rescue' ), 'options' => array( 'instant' => __( 'Instant', 'cart-rescue' ), 'hourly' => __( 'Hourly digest', 'cart-rescue' ), 'daily' => __( 'Daily digest', 'cart-rescue' ) ) ),
				),
			),
			'webhooks' => array(
				'label'  => __( 'Webhooks', 'cart-rescue' ),
				'fields' => array(
					'webhook_abandoned_on'  => array( 'type' => 'checkbox', 'label' => __( 'Enable cart.abandoned webhook', 'cart-rescue' ) ),
					'webhook_abandoned_url' => array( 'type' => 'text', 'label' => __( 'Abandoned delivery URL', 'cart-rescue' ) ),
					'webhook_recovered_on'  => array( 'type' => 'checkbox', 'label' => __( 'Enable cart.recovered webhook', 'cart-rescue' ) ),
					'webhook_recovered_url' => array( 'type' => 'text', 'label' => __( 'Recovered delivery URL', 'cart-rescue' ) ),
				),
			),
			'exit'     => array(
				'label'  => __( 'Exit Intent', 'cart-rescue' ),
				'fields' => array(
					'exit_intent_on'        => array( 'type' => 'checkbox', 'label' => __( 'Enable exit-intent popup', 'cart-rescue' ) ),
					'exit_intent_heading'   => array( 'type' => 'text', 'label' => __( 'Heading', 'cart-rescue' ) ),
					'exit_intent_body'      => array( 'type' => 'textarea', 'label' => __( 'Body', 'cart-rescue' ) ),
					'exit_intent_frequency' => array( 'type' => 'number', 'label' => __( 'Show once per (hours)', 'cart-rescue' ), 'min' => 1 ),
					'atc_capture_logged_in' => array( 'type' => 'checkbox', 'label' => __( 'Capture logged-in users on add-to-cart', 'cart-rescue' ) ),
				),
			),
			'advanced' => array(
				'label'  => __( 'Advanced', 'cart-rescue' ),
				'fields' => array(
					'debug_logging'       => array( 'type' => 'checkbox', 'label' => __( 'Enable debug logging', 'cart-rescue' ) ),
					'delete_on_uninstall' => array( 'type' => 'checkbox', 'label' => __( 'Delete all data on uninstall', 'cart-rescue' ) ),
				),
			),
		);
	}
}
