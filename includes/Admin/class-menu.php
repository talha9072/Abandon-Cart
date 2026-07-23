<?php
/**
 * Admin menu registration and page routing.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the Cart Rescue admin menu.
 */
class Menu {

	/**
	 * The capability required for all screens.
	 *
	 * @var string
	 */
	const CAP = 'manage_woocommerce';

	/**
	 * Page objects keyed by slug.
	 *
	 * @var array
	 */
	private $pages = array();

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		$this->pages = array(
			'cart-rescue'                => new DashboardPage(),
			'cart-rescue-carts'          => new CartsPage(),
			'cart-rescue-templates'      => new TemplatesPage(),
			'cart-rescue-product-report' => new ProductReport(),
			'cart-rescue-settings'       => new SettingsPage(),
			'cart-rescue-tools'          => new ToolsPage(),
		);
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
	}

	/**
	 * Add the top-level menu and submenus.
	 *
	 * @return void
	 */
	public function add_menu() {
		$cap = self::CAP;

		add_menu_page(
			__( 'Cart Rescue', 'cart-rescue' ),
			__( 'Cart Rescue', 'cart-rescue' ),
			$cap,
			'cart-rescue',
			array( $this->pages['cart-rescue'], 'render' ),
			'dashicons-cart',
			56
		);

		$submenus = array(
			'cart-rescue'                => __( 'Dashboard', 'cart-rescue' ),
			'cart-rescue-carts'          => __( 'Abandoned Carts', 'cart-rescue' ),
			'cart-rescue-templates'      => __( 'Email Templates', 'cart-rescue' ),
			'cart-rescue-product-report' => __( 'Product Report', 'cart-rescue' ),
			'cart-rescue-settings'       => __( 'Settings', 'cart-rescue' ),
			'cart-rescue-tools'          => __( 'Tools', 'cart-rescue' ),
		);

		foreach ( $submenus as $slug => $label ) {
			add_submenu_page(
				'cart-rescue',
				$label,
				$label,
				$cap,
				$slug,
				array( $this->pages[ $slug ], 'render' )
			);
		}

		// Register list-table screen options on the carts page load.
		add_action( 'load-cart-rescue_page_cart-rescue-carts', array( $this->pages['cart-rescue-carts'], 'add_screen_options' ) );
	}
}
