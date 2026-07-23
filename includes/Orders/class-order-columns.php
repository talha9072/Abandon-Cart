<?php
/**
 * Adds a "Recovered" column to the WooCommerce orders list (HPOS + legacy).
 *
 * @package CartRescue
 */

namespace CartRescue\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * Marks recovered orders in the admin orders table.
 */
class OrderColumns {

	/**
	 * Register hooks for both HPOS and legacy post-based orders.
	 *
	 * @return void
	 */
	public function register() {
		// HPOS orders screen.
		add_filter( 'woocommerce_shop_order_list_table_columns', array( $this, 'add_column' ) );
		add_action( 'woocommerce_shop_order_list_table_custom_column', array( $this, 'render_hpos' ), 10, 2 );

		// Legacy post table.
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_column' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_legacy' ), 10, 2 );
	}

	/**
	 * Insert the Recovered column before order_total.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function add_column( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			if ( 'order_total' === $key ) {
				$new['cr_recovered'] = __( 'Recovered', 'cart-rescue' );
			}
			$new[ $key ] = $label;
		}
		if ( ! isset( $new['cr_recovered'] ) ) {
			$new['cr_recovered'] = __( 'Recovered', 'cart-rescue' );
		}
		return $new;
	}

	/**
	 * Render for HPOS.
	 *
	 * @param string    $column Column key.
	 * @param \WC_Order $order  Order.
	 * @return void
	 */
	public function render_hpos( $column, $order ) {
		if ( 'cr_recovered' !== $column ) {
			return;
		}
		$this->badge( $order );
	}

	/**
	 * Render for legacy post table.
	 *
	 * @param string $column   Column key.
	 * @param int    $post_id  Order ID.
	 * @return void
	 */
	public function render_legacy( $column, $post_id ) {
		if ( 'cr_recovered' !== $column ) {
			return;
		}
		$order = wc_get_order( $post_id );
		if ( $order ) {
			$this->badge( $order );
		}
	}

	/**
	 * Output the recovered badge.
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	private function badge( $order ) {
		if ( 'yes' === $order->get_meta( '_cr_recovered' ) ) {
			echo '<span style="display:inline-block;background:#16a34a;color:#fff;padding:2px 8px;border-radius:10px;font-size:11px;">' . esc_html__( 'Recovered', 'cart-rescue' ) . '</span>';
		} else {
			echo '&mdash;';
		}
	}
}
