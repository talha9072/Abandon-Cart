<?php
/**
 * Plugin Name:       Cart Rescue for WooCommerce
 * Plugin URI:        https://example.com/cart-rescue
 * Description:       Recover abandoned WooCommerce carts with scheduled email sequences, coupons, exit-intent, bot filtering, and full analytics. Coupons, dashboard, and exit-intent included free. No telemetry. Recovery links can't hijack accounts.
 * Version:           1.0.0
 * Author:            Cart Rescue
 * Author URI:        https://example.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cart-rescue
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   10.9
 *
 * @package CartRescue
 */

defined( 'ABSPATH' ) || exit;

// ---------------------------------------------------------------------------
// Constants.
// ---------------------------------------------------------------------------
define( 'CR_VERSION', '1.0.0' );
define( 'CR_DB_VERSION', '1.0.0' );
define( 'CR_FILE', __FILE__ );
define( 'CR_PATH', plugin_dir_path( __FILE__ ) );
define( 'CR_URL', plugin_dir_url( __FILE__ ) );
define( 'CR_BASENAME', plugin_basename( __FILE__ ) );

// ---------------------------------------------------------------------------
// Autoloader.
// ---------------------------------------------------------------------------
require_once CR_PATH . 'includes/class-autoloader.php';
CartRescue\Autoloader::register();

// Global helper functions (needed during activation, admin, and frontend).
require_once CR_PATH . 'includes/functions.php';

/**
 * Minimum PHP guard.
 *
 * @return bool True when the environment is too old.
 */
function cr_php_too_old() {
	return version_compare( PHP_VERSION, '7.4', '<' );
}

// ---------------------------------------------------------------------------
// HPOS + Blocks compatibility declaration. Must run on before_woocommerce_init.
// ---------------------------------------------------------------------------
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CR_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CR_FILE, true );
		}
	}
);

// ---------------------------------------------------------------------------
// Activation / deactivation.
// ---------------------------------------------------------------------------
register_activation_hook(
	__FILE__,
	function () {
		if ( cr_php_too_old() ) {
			return;
		}
		require_once CR_PATH . 'includes/class-activator.php';
		CartRescue\Activator::activate();
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		require_once CR_PATH . 'includes/class-deactivator.php';
		CartRescue\Deactivator::deactivate();
	}
);

// ---------------------------------------------------------------------------
// Dependency guards. Boot only when WooCommerce and PHP are adequate.
// ---------------------------------------------------------------------------
add_action(
	'plugins_loaded',
	function () {
		// PHP version guard.
		if ( cr_php_too_old() ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>';
					echo esc_html(
						sprintf(
							/* translators: %s: required PHP version. */
							__( 'Cart Rescue for WooCommerce requires PHP %s or higher. The plugin is inactive.', 'cart-rescue' ),
							'7.4'
						)
					);
					echo '</p></div>';
				}
			);
			return;
		}

		// WooCommerce guard.
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>';
					echo esc_html__( 'Cart Rescue for WooCommerce requires WooCommerce to be installed and active.', 'cart-rescue' );
					echo '</p></div>';
				}
			);
			return;
		}

		CartRescue\Plugin::instance()->boot();
	},
	10
);

// ---------------------------------------------------------------------------
// Load text domain.
// ---------------------------------------------------------------------------
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'cart-rescue', false, dirname( CR_BASENAME ) . '/languages' );
	}
);
