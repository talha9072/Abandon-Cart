<?php
/**
 * Dashboard admin page.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

use CartRescue\Data\StatsRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the analytics dashboard.
 */
class DashboardPage {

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
		list( $from, $to ) = self::range_bounds( $range );

		$stats    = new StatsRepository();
		$overview = $stats->overview( $from, $to );
		$series   = $stats->daily_series( $from, $to );
		$per_tpl  = $stats->template_performance( $from, $to );
		$top_prod = $stats->top_abandoned_products( $from, $to, 5 );
		$recent   = $stats->recent_recoveries( 10 );

		$currency = get_woocommerce_currency();
		?>
		<div class="wrap cr-dashboard">
			<h1><?php esc_html_e( 'Cart Rescue Dashboard', 'cart-rescue' ); ?></h1>

			<form method="get" class="cr-range-form">
				<input type="hidden" name="page" value="cart-rescue" />
				<select name="range" onchange="this.form.submit()">
					<?php foreach ( self::ranges() as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $range, $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</form>

			<div class="cr-cards">
				<?php
				$this->card( __( 'Abandoned', 'cart-rescue' ), $overview['abandoned_count'], wp_strip_all_tags( cr_price( $overview['abandoned_value'], $currency ) ) );
				$this->card( __( 'Recovered', 'cart-rescue' ), $overview['recovered_count'], wp_strip_all_tags( cr_price( $overview['recovered_value'], $currency ) ), 'cr-card-win' );
				$this->card( __( 'Recovery rate', 'cart-rescue' ), $overview['recovery_rate'] . '%', '' );
				$this->card( __( 'Emails sent', 'cart-rescue' ), $overview['emails_sent'], '' );
				$this->card( __( 'Open rate', 'cart-rescue' ), $overview['open_rate'] . '%', '' );
				$this->card( __( 'Click rate', 'cart-rescue' ), $overview['click_rate'] . '%', '' );
				?>
			</div>

			<div class="cr-panel">
				<h2><?php esc_html_e( 'Abandoned vs recovered', 'cart-rescue' ); ?></h2>
				<canvas id="cr-chart" height="90"></canvas>
			</div>

			<div class="cr-panel">
				<h2><?php esc_html_e( 'Performance by template', 'cart-rescue' ); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Template', 'cart-rescue' ); ?></th>
							<th><?php esc_html_e( 'Sent', 'cart-rescue' ); ?></th>
							<th><?php esc_html_e( 'Opened', 'cart-rescue' ); ?></th>
							<th><?php esc_html_e( 'Clicked', 'cart-rescue' ); ?></th>
							<th><?php esc_html_e( 'Recovered', 'cart-rescue' ); ?></th>
							<th><?php esc_html_e( 'Revenue', 'cart-rescue' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $per_tpl ) ) : ?>
							<tr><td colspan="6"><?php esc_html_e( 'No data yet.', 'cart-rescue' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $per_tpl as $t ) : ?>
								<tr>
									<td><?php echo esc_html( $t->name ); ?></td>
									<td><?php echo (int) $t->sent; ?></td>
									<td><?php echo (int) $t->opened; ?></td>
									<td><?php echo (int) $t->clicked; ?></td>
									<td><?php echo (int) $t->recovered; ?></td>
									<td><?php echo wp_kses_post( cr_price( $t->revenue, $currency ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<div class="cr-columns">
				<div class="cr-panel">
					<h2><?php esc_html_e( 'Top abandoned products', 'cart-rescue' ); ?></h2>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Product', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'Times', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'Value', 'cart-rescue' ); ?></th></tr></thead>
						<tbody>
							<?php if ( empty( $top_prod ) ) : ?>
								<tr><td colspan="3"><?php esc_html_e( 'No data yet.', 'cart-rescue' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $top_prod as $p ) : $product = wc_get_product( $p->product_id ); ?>
									<tr>
										<td><?php echo esc_html( $product ? $product->get_name() : '#' . $p->product_id ); ?></td>
										<td><?php echo (int) $p->times_abandoned; ?></td>
										<td><?php echo wp_kses_post( cr_price( $p->value_abandoned, $currency ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>

				<div class="cr-panel">
					<h2><?php esc_html_e( 'Recent recoveries', 'cart-rescue' ); ?></h2>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Customer', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'Total', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'When', 'cart-rescue' ); ?></th></tr></thead>
						<tbody>
							<?php if ( empty( $recent ) ) : ?>
								<tr><td colspan="3"><?php esc_html_e( 'No recoveries yet.', 'cart-rescue' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $recent as $r ) : ?>
									<tr>
										<td><?php echo esc_html( $r->email ); ?></td>
										<td><?php echo wp_kses_post( cr_price( $r->recovered_total, $r->currency ) ); ?></td>
										<td><?php echo esc_html( human_time_diff( strtotime( $r->recovered_at . ' UTC' ) ) . ' ' . __( 'ago', 'cart-rescue' ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<script>
			window.crChartData = <?php echo wp_json_encode( $series ); ?>;
			window.crChartLabels = {
				abandoned: <?php echo wp_json_encode( __( 'Abandoned', 'cart-rescue' ) ); ?>,
				recovered: <?php echo wp_json_encode( __( 'Recovered', 'cart-rescue' ) ); ?>
			};
		</script>
		<?php
	}

	/**
	 * Render one stat card.
	 *
	 * @param string $label Label.
	 * @param mixed  $value Big number.
	 * @param string $sub   Subtext.
	 * @param string $class Extra CSS class.
	 * @return void
	 */
	private function card( $label, $value, $sub = '', $class = '' ) {
		echo '<div class="cr-card ' . esc_attr( $class ) . '">';
		echo '<span class="cr-card-label">' . esc_html( $label ) . '</span>';
		echo '<span class="cr-card-value">' . esc_html( $value ) . '</span>';
		if ( $sub ) {
			echo '<span class="cr-card-sub">' . esc_html( $sub ) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * Available ranges.
	 *
	 * @return array
	 */
	public static function ranges() {
		return array(
			'today' => __( 'Today', 'cart-rescue' ),
			'7d'    => __( 'Last 7 days', 'cart-rescue' ),
			'30d'   => __( 'Last 30 days', 'cart-rescue' ),
			'90d'   => __( 'Last 90 days', 'cart-rescue' ),
		);
	}

	/**
	 * Resolve a range key to [from_utc, to_utc].
	 *
	 * @param string $range Range key.
	 * @return array
	 */
	public static function range_bounds( $range ) {
		$to   = current_time( 'timestamp', true );
		$days = 30;
		switch ( $range ) {
			case 'today':
				$days = 0;
				break;
			case '7d':
				$days = 7;
				break;
			case '90d':
				$days = 90;
				break;
			case '30d':
			default:
				$days = 30;
		}
		$from = $to - $days * DAY_IN_SECONDS;
		return array( gmdate( 'Y-m-d 00:00:00', $from ), gmdate( 'Y-m-d 23:59:59', $to ) );
	}
}
