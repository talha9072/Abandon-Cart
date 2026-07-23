<?php
/**
 * Product report page: abandoned vs recovered per product.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

use CartRescue\Data\StatsRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the product-level abandonment/recovery report.
 */
class ProductReport {

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Menu::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'cart-rescue' ) );
		}

		$range = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30d'; // phpcs:ignore WordPress.Security.NonceVerification
		list( $from, $to ) = DashboardPage::range_bounds( $range );

		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'value_abandoned'; // phpcs:ignore WordPress.Security.NonceVerification
		$order   = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC'; // phpcs:ignore WordPress.Security.NonceVerification
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$per     = 20;

		$stats = new StatsRepository();
		$rows  = $stats->product_report( $from, $to, $orderby, $order, $per, ( $paged - 1 ) * $per );
		$total = $stats->product_report_count( $from, $to );
		$pages = (int) ceil( $total / $per );

		$currency = get_woocommerce_currency();
		$base_url = add_query_arg( array( 'page' => 'cart-rescue-product-report', 'range' => $range ), admin_url( 'admin.php' ) );

		$export_url = wp_nonce_url( add_query_arg( array( 'cr_action' => 'export_products', 'range' => $range ), admin_url( 'admin.php?page=cart-rescue-tools' ) ), 'cr_tools' );
		?>
		<div class="wrap cr-product-report">
			<h1><?php esc_html_e( 'Product Report', 'cart-rescue' ); ?></h1>

			<form method="get" style="margin:12px 0;">
				<input type="hidden" name="page" value="cart-rescue-product-report" />
				<select name="range" onchange="this.form.submit()">
					<?php foreach ( DashboardPage::ranges() as $k => $l ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $range, $k ); ?>><?php echo esc_html( $l ); ?></option>
					<?php endforeach; ?>
				</select>
				<a href="<?php echo esc_url( $export_url ); ?>" class="button"><?php esc_html_e( 'Export CSV', 'cart-rescue' ); ?></a>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Product', 'cart-rescue' ); ?></th>
						<?php
						$cols = array(
							'times_abandoned' => __( 'Times abandoned', 'cart-rescue' ),
							'qty_abandoned'   => __( 'Qty abandoned', 'cart-rescue' ),
							'value_abandoned' => __( 'Value abandoned', 'cart-rescue' ),
							'times_recovered' => __( 'Times recovered', 'cart-rescue' ),
							'qty_recovered'   => __( 'Qty recovered', 'cart-rescue' ),
							'value_recovered' => __( 'Value recovered', 'cart-rescue' ),
						);
						foreach ( $cols as $col => $label ) :
							$new_order = ( $orderby === $col && 'DESC' === $order ) ? 'asc' : 'desc';
							$sort_url  = add_query_arg( array( 'orderby' => $col, 'order' => $new_order ), $base_url );
							?>
							<th><a href="<?php echo esc_url( $sort_url ); ?>"><?php echo esc_html( $label ); ?></a></th>
						<?php endforeach; ?>
						<th><?php esc_html_e( 'Recovery rate', 'cart-rescue' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'No data for this range.', 'cart-rescue' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rows as $r ) : ?>
							<?php
							$product = wc_get_product( $r->product_id );
							$rate    = $r->times_abandoned > 0 ? round( $r->times_recovered / $r->times_abandoned * 100, 1 ) : 0;
							?>
							<tr>
								<td><?php echo esc_html( $product ? $product->get_name() : '#' . $r->product_id ); ?><?php echo $product && $product->get_sku() ? ' <span class="description">(' . esc_html( $product->get_sku() ) . ')</span>' : ''; ?></td>
								<td><?php echo (int) $r->times_abandoned; ?></td>
								<td><?php echo (int) $r->qty_abandoned; ?></td>
								<td><?php echo wp_kses_post( cr_price( $r->value_abandoned, $currency ) ); ?></td>
								<td><?php echo (int) $r->times_recovered; ?></td>
								<td><?php echo (int) $r->qty_recovered; ?></td>
								<td><?php echo wp_kses_post( cr_price( $r->value_recovered, $currency ) ); ?></td>
								<td><?php echo esc_html( $rate . '%' ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%', $base_url ),
								'format'  => '',
								'current' => $paged,
								'total'   => $pages,
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</div>
		<?php
	}
}
