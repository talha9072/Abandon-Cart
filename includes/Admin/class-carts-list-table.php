<?php
/**
 * WP_List_Table for abandoned carts.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists captured carts with filters, views, and actions.
 */
class CartsListTable extends \WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'cart',
				'plural'   => 'carts',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'        => '<input type="checkbox" />',
			'customer'  => __( 'Customer', 'cart-rescue' ),
			'cart'      => __( 'Cart', 'cart-rescue' ),
			'total'     => __( 'Total', 'cart-rescue' ),
			'status'    => __( 'Status', 'cart-rescue' ),
			'emails'    => __( 'Emails', 'cart-rescue' ),
			'activity'  => __( 'Last Activity', 'cart-rescue' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'total'    => array( 'cart_total', false ),
			'activity' => array( 'updated_at', true ),
			'emails'   => array( 'emails_sent', false ),
		);
	}

	/**
	 * Status views.
	 *
	 * @return array
	 */
	public function get_views() {
		$base    = menu_page_url( 'cart-rescue-carts', false );
		$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification
		$statuses = array(
			'all'       => __( 'All', 'cart-rescue' ),
			'active'    => __( 'Active', 'cart-rescue' ),
			'abandoned' => __( 'Abandoned', 'cart-rescue' ),
			'recovered' => __( 'Recovered', 'cart-rescue' ),
			'lost'      => __( 'Lost', 'cart-rescue' ),
			'ignored'   => __( 'Filtered', 'cart-rescue' ),
		);
		$links = array();
		foreach ( $statuses as $key => $label ) {
			$url            = 'all' === $key ? $base : add_query_arg( 'status', $key, $base );
			$class          = $current === $key ? ' class="current"' : '';
			$links[ $key ] = sprintf( '<a href="%s"%s>%s</a>', esc_url( $url ), $class, esc_html( $label ) );
		}
		return $links;
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	public function get_bulk_actions() {
		return array(
			'delete'    => __( 'Delete', 'cart-rescue' ),
			'mark_lost' => __( 'Mark as lost', 'cart-rescue' ),
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="cart[]" value="%d" />', (int) $item->id );
	}

	/**
	 * Customer column with row actions.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	public function column_customer( $item ) {
		$name = trim( $item->first_name . ' ' . $item->last_name );
		$name = $name ? $name : __( 'Guest', 'cart-rescue' );

		$detail_url = add_query_arg(
			array(
				'page'    => 'cart-rescue-carts',
				'cart_id' => (int) $item->id,
			),
			admin_url( 'admin.php' )
		);

		$recover_url = add_query_arg( 'cr_recover', $item->recovery_token, wc_get_checkout_url() );

		$actions = array(
			'view'   => sprintf( '<a href="%s">%s</a>', esc_url( $detail_url ), esc_html__( 'View details', 'cart-rescue' ) ),
			'copy'   => sprintf( '<a href="#" class="cr-copy-link" data-url="%s">%s</a>', esc_attr( $recover_url ), esc_html__( 'Copy recovery link', 'cart-rescue' ) ),
			'lost'   => sprintf( '<a href="%s">%s</a>', esc_url( $this->action_url( 'mark_lost', $item->id ) ), esc_html__( 'Mark lost', 'cart-rescue' ) ),
			'delete' => sprintf( '<a href="%s" onclick="return confirm(\'%s\')">%s</a>', esc_url( $this->action_url( 'delete', $item->id ) ), esc_js( __( 'Delete this cart?', 'cart-rescue' ) ), esc_html__( 'Delete', 'cart-rescue' ) ),
		);

		return sprintf(
			'<strong><a href="%s">%s</a></strong><br><span style="color:#666;">%s</span>%s',
			esc_url( $detail_url ),
			esc_html( $name ),
			esc_html( $item->email ),
			$this->row_actions( $actions )
		);
	}

	/**
	 * Cart contents column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	public function column_cart( $item ) {
		$items = json_decode( (string) $item->cart_contents, true );
		$count = (int) $item->cart_item_count;
		if ( ! is_array( $items ) || empty( $items ) ) {
			return esc_html( sprintf( _n( '%d item', '%d items', $count, 'cart-rescue' ), $count ) );
		}
		$names = array_map(
			function ( $i ) {
				return isset( $i['name'] ) ? $i['name'] : '';
			},
			array_slice( $items, 0, 3 )
		);
		$out = esc_html( implode( ', ', array_filter( $names ) ) );
		if ( count( $items ) > 3 ) {
			$out .= ' ' . esc_html( sprintf( __( '+%d more', 'cart-rescue' ), count( $items ) - 3 ) );
		}
		return $out;
	}

	/**
	 * Total column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	public function column_total( $item ) {
		return wp_kses_post( cr_price( $item->cart_total, $item->currency ) );
	}

	/**
	 * Status badge column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	public function column_status( $item ) {
		$colors = array(
			'active'    => '#64748b',
			'abandoned' => '#d97706',
			'recovered' => '#16a34a',
			'completed' => '#0891b2',
			'lost'      => '#dc2626',
			'ignored'   => '#9333ea',
		);
		$color = $colors[ $item->status ] ?? '#64748b';
		$label = ucfirst( $item->status );
		$badge = sprintf( '<span style="display:inline-block;background:%s;color:#fff;padding:2px 8px;border-radius:10px;font-size:11px;">%s</span>', esc_attr( $color ), esc_html( $label ) );
		if ( 'ignored' === $item->status && $item->bot_reasons ) {
			$badge .= '<br><span style="color:#999;font-size:11px;">' . esc_html( $item->bot_reasons ) . '</span>';
		}
		return $badge;
	}

	/**
	 * Emails column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	public function column_emails( $item ) {
		return (int) $item->emails_sent;
	}

	/**
	 * Activity column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	public function column_activity( $item ) {
		return esc_html( human_time_diff( strtotime( $item->updated_at . ' UTC' ) ) . ' ' . __( 'ago', 'cart-rescue' ) );
	}

	/**
	 * Build a nonce'd single-action URL.
	 *
	 * @param string $action Action.
	 * @param int    $id     Cart ID.
	 * @return string
	 */
	private function action_url( $action, $id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'page'      => 'cart-rescue-carts',
					'cr_action' => $action,
					'cart'      => (int) $id,
				),
				admin_url( 'admin.php' )
			),
			'cr_cart_action'
		);
	}

	/**
	 * Prepare items.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$per_page = $this->get_items_per_page( 'cr_carts_per_page', 20 );
		$paged    = $this->get_pagenum();

		$args = array(
			'status'    => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all', // phpcs:ignore WordPress.Security.NonceVerification
			'search'    => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			'orderby'   => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'updated_at', // phpcs:ignore WordPress.Security.NonceVerification
			'order'     => isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc', // phpcs:ignore WordPress.Security.NonceVerification
			'min_total' => isset( $_GET['min_total'] ) ? sanitize_text_field( wp_unslash( $_GET['min_total'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			'max_total' => isset( $_GET['max_total'] ) ? sanitize_text_field( wp_unslash( $_GET['max_total'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			'per_page'  => $per_page,
			'offset'    => ( $paged - 1 ) * $per_page,
		);

		$total = cr_carts()->count_query( $args );
		$this->items = cr_carts()->query( $args );

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			)
		);

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
	}

	/**
	 * Empty-state text.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No carts found.', 'cart-rescue' );
	}
}
