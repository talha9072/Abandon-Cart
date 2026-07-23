<?php
/**
 * Installation, schema creation, migrations, and default data.
 *
 * @package CartRescue
 */

namespace CartRescue;

use CartRescue\Data\TemplateRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Creates database tables and seeds defaults.
 */
class Install {

	/**
	 * Run install / upgrade routines.
	 *
	 * @return void
	 */
	public static function run() {
		self::create_tables();
		self::seed_default_templates();
		self::set_default_options();

		update_option( 'cr_db_version', CR_DB_VERSION );
		if ( false === get_option( 'cr_install_time', false ) ) {
			update_option( 'cr_install_time', current_time( 'mysql', true ) );
		}
	}

	/**
	 * Create or update custom tables via dbDelta().
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$prefix          = $wpdb->prefix . 'cr_';

		$carts = "CREATE TABLE {$prefix}carts (
			id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			session_key       VARCHAR(64)     NOT NULL,
			recovery_token    VARCHAR(64)     NOT NULL,
			user_id           BIGINT UNSIGNED NOT NULL DEFAULT 0,
			email             VARCHAR(191)    NOT NULL DEFAULT '',
			phone             VARCHAR(32)     NOT NULL DEFAULT '',
			first_name        VARCHAR(100)    NOT NULL DEFAULT '',
			last_name         VARCHAR(100)    NOT NULL DEFAULT '',
			cart_contents     LONGTEXT        NULL,
			cart_item_count   INT UNSIGNED    NOT NULL DEFAULT 0,
			cart_total        DECIMAL(20,6)   NOT NULL DEFAULT 0,
			currency          CHAR(3)         NOT NULL DEFAULT '',
			applied_coupons   TEXT            NULL,
			billing_fields    LONGTEXT        NULL,
			shipping_fields   LONGTEXT        NULL,
			status            VARCHAR(20)     NOT NULL DEFAULT 'active',
			order_id          BIGINT UNSIGNED NOT NULL DEFAULT 0,
			recovered_total   DECIMAL(20,6)   NOT NULL DEFAULT 0,
			emails_sent       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			unsubscribed      TINYINT(1)      NOT NULL DEFAULT 0,
			consent           TINYINT(1)      NOT NULL DEFAULT 0,
			language          VARCHAR(10)     NOT NULL DEFAULT '',
			ip_address        VARCHAR(45)     NOT NULL DEFAULT '',
			source            VARCHAR(20)     NOT NULL DEFAULT 'classic',
			bot_score         TINYINT UNSIGNED NOT NULL DEFAULT 0,
			bot_reasons       VARCHAR(191)    NOT NULL DEFAULT '',
			created_at        DATETIME        NOT NULL,
			updated_at        DATETIME        NOT NULL,
			abandoned_at      DATETIME        NULL,
			recovered_at      DATETIME        NULL,
			PRIMARY KEY (id),
			UNIQUE KEY recovery_token (recovery_token),
			KEY session_key (session_key),
			KEY email (email),
			KEY status_updated (status, updated_at),
			KEY order_id (order_id)
		) {$charset_collate};";

		$templates = "CREATE TABLE {$prefix}templates (
			id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name              VARCHAR(191)    NOT NULL DEFAULT '',
			subject           VARCHAR(255)    NOT NULL DEFAULT '',
			preheader         VARCHAR(255)    NOT NULL DEFAULT '',
			body              LONGTEXT        NULL,
			delay_value       INT UNSIGNED    NOT NULL DEFAULT 1,
			delay_unit        VARCHAR(10)     NOT NULL DEFAULT 'hours',
			is_active         TINYINT(1)      NOT NULL DEFAULT 1,
			coupon_mode       VARCHAR(20)     NOT NULL DEFAULT 'none',
			coupon_code       VARCHAR(100)    NOT NULL DEFAULT '',
			discount_type     VARCHAR(20)     NOT NULL DEFAULT 'percent',
			discount_amount   DECIMAL(20,6)   NOT NULL DEFAULT 0,
			coupon_expiry_days INT UNSIGNED   NOT NULL DEFAULT 7,
			free_shipping     TINYINT(1)      NOT NULL DEFAULT 0,
			min_cart_total    DECIMAL(20,6)   NOT NULL DEFAULT 0,
			max_cart_total    DECIMAL(20,6)   NOT NULL DEFAULT 0,
			sort_order        INT             NOT NULL DEFAULT 0,
			created_at        DATETIME        NOT NULL,
			updated_at        DATETIME        NOT NULL,
			PRIMARY KEY (id),
			KEY active_order (is_active, sort_order)
		) {$charset_collate};";

		$email_log = "CREATE TABLE {$prefix}email_log (
			id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			cart_id           BIGINT UNSIGNED NOT NULL,
			template_id       BIGINT UNSIGNED NOT NULL,
			email             VARCHAR(191)    NOT NULL DEFAULT '',
			tracking_token    VARCHAR(64)     NOT NULL,
			subject           VARCHAR(255)    NOT NULL DEFAULT '',
			coupon_code       VARCHAR(100)    NOT NULL DEFAULT '',
			status            VARCHAR(20)     NOT NULL DEFAULT 'scheduled',
			scheduled_at      DATETIME        NOT NULL,
			sent_at           DATETIME        NULL,
			opened_at         DATETIME        NULL,
			clicked_at        DATETIME        NULL,
			open_count        INT UNSIGNED    NOT NULL DEFAULT 0,
			click_count       INT UNSIGNED    NOT NULL DEFAULT 0,
			error_message     TEXT            NULL,
			attempts          TINYINT UNSIGNED NOT NULL DEFAULT 0,
			created_at        DATETIME        NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY tracking_token (tracking_token),
			KEY cart_id (cart_id),
			KEY queue (status, scheduled_at),
			KEY cart_template (cart_id, template_id)
		) {$charset_collate};";

		$product_stats = "CREATE TABLE {$prefix}product_stats (
			id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			cart_id        BIGINT UNSIGNED NOT NULL,
			product_id     BIGINT UNSIGNED NOT NULL,
			variation_id   BIGINT UNSIGNED NOT NULL DEFAULT 0,
			quantity       INT UNSIGNED    NOT NULL DEFAULT 0,
			line_total     DECIMAL(20,6)   NOT NULL DEFAULT 0,
			status         VARCHAR(20)     NOT NULL DEFAULT 'abandoned',
			recorded_at    DATETIME        NOT NULL,
			PRIMARY KEY (id),
			KEY product_status (product_id, status),
			KEY cart_id (cart_id),
			KEY recorded_at (recorded_at)
		) {$charset_collate};";

		dbDelta( $carts );
		dbDelta( $templates );
		dbDelta( $email_log );
		dbDelta( $product_stats );
	}

	/**
	 * Seed the three default email templates on first install.
	 *
	 * @return void
	 */
	public static function seed_default_templates() {
		$repo = new TemplateRepository();
		if ( $repo->count() > 0 ) {
			return;
		}

		$dir = CR_PATH . 'includes/Emails/views/defaults/';

		$defaults = array(
			array(
				'name'            => __( 'First reminder', 'cart-rescue' ),
				'subject'         => __( 'You left something behind', 'cart-rescue' ),
				'preheader'       => __( 'Your cart is waiting for you.', 'cart-rescue' ),
				'body'            => self::read_default( $dir . 'first-reminder.php' ),
				'delay_value'     => 1,
				'delay_unit'      => 'hours',
				'coupon_mode'     => 'none',
				'sort_order'      => 0,
			),
			array(
				'name'            => __( 'Second reminder with coupon', 'cart-rescue' ),
				'subject'         => __( "Still thinking it over? Here's 10% off", 'cart-rescue' ),
				'preheader'       => __( 'A little something to help you decide.', 'cart-rescue' ),
				'body'            => self::read_default( $dir . 'second-reminder.php' ),
				'delay_value'     => 24,
				'delay_unit'      => 'hours',
				'coupon_mode'     => 'generate',
				'discount_type'   => 'percent',
				'discount_amount' => 10,
				'coupon_expiry_days' => 7,
				'sort_order'      => 1,
			),
			array(
				'name'            => __( 'Final reminder', 'cart-rescue' ),
				'subject'         => __( 'Last chance — your cart expires soon', 'cart-rescue' ),
				'preheader'       => __( "Don't miss out on your items.", 'cart-rescue' ),
				'body'            => self::read_default( $dir . 'final-reminder.php' ),
				'delay_value'     => 72,
				'delay_unit'      => 'hours',
				'coupon_mode'     => 'generate',
				'discount_type'   => 'percent',
				'discount_amount' => 10,
				'coupon_expiry_days' => 3,
				'sort_order'      => 2,
			),
		);

		foreach ( $defaults as $data ) {
			$repo->create( $data );
		}
	}

	/**
	 * Read a seed template body file.
	 *
	 * @param string $path Absolute path.
	 * @return string
	 */
	private static function read_default( $path ) {
		if ( is_readable( $path ) ) {
			ob_start();
			include $path;
			return (string) ob_get_clean();
		}
		return '';
	}

	/**
	 * Establish default option values without clobbering existing settings.
	 *
	 * @return void
	 */
	public static function set_default_options() {
		$settings = get_option( 'cr_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$settings = wp_parse_args( $settings, Settings::defaults() );
		update_option( 'cr_settings', $settings );

		if ( false === get_option( 'cr_webhook_secret', false ) ) {
			update_option( 'cr_webhook_secret', bin2hex( random_bytes( 20 ) ) );
		}
	}
}
