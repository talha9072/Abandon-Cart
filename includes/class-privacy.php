<?php
/**
 * GDPR personal-data exporter, eraser, and privacy policy text.
 *
 * @package CartRescue
 */

namespace CartRescue;

defined( 'ABSPATH' ) || exit;

/**
 * Registers WordPress privacy tooling for cart data.
 */
class Privacy {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'admin_init', array( $this, 'add_policy_text' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['cart-rescue'] = array(
			'exporter_friendly_name' => __( 'Cart Rescue', 'cart-rescue' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['cart-rescue'] = array(
			'eraser_friendly_name' => __( 'Cart Rescue', 'cart-rescue' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export cart data for an email.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public function export( $email, $page = 1 ) {
		global $wpdb;
		$table = cr_carts()->table();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s", $email )
		);

		$export_items = array();
		foreach ( $rows as $row ) {
			$data = array(
				array(
					'name'  => __( 'Cart ID', 'cart-rescue' ),
					'value' => $row->id,
				),
				array(
					'name'  => __( 'Name', 'cart-rescue' ),
					'value' => trim( $row->first_name . ' ' . $row->last_name ),
				),
				array(
					'name'  => __( 'Email', 'cart-rescue' ),
					'value' => $row->email,
				),
				array(
					'name'  => __( 'Cart total', 'cart-rescue' ),
					'value' => $row->cart_total . ' ' . $row->currency,
				),
				array(
					'name'  => __( 'Status', 'cart-rescue' ),
					'value' => $row->status,
				),
				array(
					'name'  => __( 'Created', 'cart-rescue' ),
					'value' => $row->created_at,
				),
			);
			$export_items[] = array(
				'group_id'    => 'cart-rescue',
				'group_label' => __( 'Abandoned carts', 'cart-rescue' ),
				'item_id'     => 'cart-' . $row->id,
				'data'        => $data,
			);
		}

		return array(
			'data' => $export_items,
			'done' => true,
		);
	}

	/**
	 * Erase cart data for an email.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public function erase( $email, $page = 1 ) {
		global $wpdb;
		$table = cr_carts()->table();
		$ids   = $wpdb->get_col( // phpcs:ignore WordPress.DB
			$wpdb->prepare( "SELECT id FROM {$table} WHERE email = %s", $email )
		);
		$removed = 0;
		foreach ( $ids as $id ) {
			if ( cr_carts()->delete( $id ) ) {
				$removed++;
			}
		}

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Suggest privacy-policy text.
	 *
	 * @return void
	 */
	public function add_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = __( 'When you begin checkout but do not complete your order, we store your email address, name, and cart contents so we can send you a reminder. You can unsubscribe from these reminders at any time using the link in each email.', 'cart-rescue' );
		wp_add_privacy_policy_content( 'Cart Rescue for WooCommerce', wp_kses_post( wpautop( $content ) ) );
	}
}
