<?php
/**
 * Admin asset enqueue.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Loads admin CSS/JS + Chart.js on Cart Rescue screens only.
 */
class Assets {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue on plugin pages.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( false === strpos( (string) $hook, 'cart-rescue' ) ) {
			return;
		}

		wp_enqueue_style( 'cr-admin', CR_URL . 'assets/css/admin.css', array(), CR_VERSION );

		// Chart.js (bundled locally).
		wp_enqueue_script( 'cr-chartjs', CR_URL . 'assets/vendor/chart.min.js', array(), '4.4.1', true );

		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_enqueue_script( 'cr-admin', CR_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable', 'cr-chartjs' ), CR_VERSION, true );

		// Media + color picker for settings.
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );

		wp_localize_script(
			'cr-admin',
			'crAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cr_admin' ),
				'i18n'    => array(
					'copied'   => __( 'Copied!', 'cart-rescue' ),
					'testPrompt' => __( 'Send a test email to:', 'cart-rescue' ),
					'sending'  => __( 'Sending…', 'cart-rescue' ),
				),
			)
		);
	}
}
