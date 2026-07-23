<?php
/**
 * Tools page: CSV export, run jobs, view log, reset, importer.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

use CartRescue\Cron\Jobs;
use CartRescue\Emails\Dispatcher;

defined( 'ABSPATH' ) || exit;

/**
 * Maintenance and data tools.
 */
class ToolsPage {

	/**
	 * Notices collected during action handling, shown in render().
	 *
	 * @var array
	 */
	private $notices = array();

	/**
	 * Render + handle tool actions.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Menu::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'cart-rescue' ) );
		}

		$this->handle_actions();

		$importer     = new Importer();
		$can_import   = $importer->benchmark_present();
		$webhook_log  = get_option( 'cr_webhook_log', array() );
		?>
		<div class="wrap cr-tools">
			<h1><?php esc_html_e( 'Cart Rescue Tools', 'cart-rescue' ); ?></h1>
			<?php foreach ( $this->notices as $n ) : ?>
				<div class="notice notice-<?php echo esc_attr( $n[1] ); ?> is-dismissible"><p><?php echo esc_html( $n[0] ); ?></p></div>
			<?php endforeach; ?>

			<div class="cr-panel">
				<h2><?php esc_html_e( 'Export', 'cart-rescue' ); ?></h2>
				<a href="<?php echo esc_url( $this->action_url( 'export_carts' ) ); ?>" class="button"><?php esc_html_e( 'Export carts to CSV', 'cart-rescue' ); ?></a>
			</div>

			<div class="cr-panel">
				<h2><?php esc_html_e( 'Run jobs now', 'cart-rescue' ); ?></h2>
				<a href="<?php echo esc_url( $this->action_url( 'run_detect' ) ); ?>" class="button"><?php esc_html_e( 'Run abandonment detector', 'cart-rescue' ); ?></a>
				<a href="<?php echo esc_url( $this->action_url( 'run_queue' ) ); ?>" class="button"><?php esc_html_e( 'Process email queue', 'cart-rescue' ); ?></a>
			</div>

			<div class="cr-panel">
				<h2><?php esc_html_e( 'Import from another plugin', 'cart-rescue' ); ?></h2>
				<?php if ( $can_import ) : ?>
					<p><?php esc_html_e( 'A compatible abandoned-cart plugin was detected. Its data is read-only and will never be modified.', 'cart-rescue' ); ?></p>
					<a href="<?php echo esc_url( $this->action_url( 'import_dry' ) ); ?>" class="button"><?php esc_html_e( 'Dry run (show counts)', 'cart-rescue' ); ?></a>
					<a href="<?php echo esc_url( $this->action_url( 'import_run' ) ); ?>" class="button button-primary"><?php esc_html_e( 'Import now', 'cart-rescue' ); ?></a>
				<?php else : ?>
					<p><?php esc_html_e( 'No compatible source plugin tables were found.', 'cart-rescue' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="cr-panel">
				<h2><?php esc_html_e( 'Webhook delivery log', 'cart-rescue' ); ?></h2>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Time', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'URL', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'Code', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'Attempt', 'cart-rescue' ); ?></th></tr></thead>
					<tbody>
						<?php if ( empty( $webhook_log ) ) : ?>
							<tr><td colspan="4"><?php esc_html_e( 'No deliveries yet.', 'cart-rescue' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( array_slice( $webhook_log, 0, 20 ) as $entry ) : ?>
								<tr>
									<td><?php echo esc_html( $entry['time'] ?? '' ); ?></td>
									<td><?php echo esc_html( $entry['url'] ?? '' ); ?></td>
									<td><?php echo (int) ( $entry['code'] ?? 0 ); ?></td>
									<td><?php echo (int) ( $entry['attempt'] ?? 0 ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<div class="cr-panel cr-danger">
				<h2><?php esc_html_e( 'Danger zone', 'cart-rescue' ); ?></h2>
				<form method="post" onsubmit="return confirm('<?php echo esc_js( __( 'This permanently deletes data. Continue?', 'cart-rescue' ) ); ?>');">
					<?php wp_nonce_field( 'cr_tools' ); ?>
					<p>
						<label><?php esc_html_e( 'Type DELETE to confirm:', 'cart-rescue' ); ?> <input type="text" name="cr_confirm" /></label>
					</p>
					<button type="submit" name="cr_action" value="reset_carts" class="button"><?php esc_html_e( 'Delete all carts', 'cart-rescue' ); ?></button>
					<button type="submit" name="cr_action" value="reset_logs" class="button"><?php esc_html_e( 'Delete all email logs', 'cart-rescue' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Build a nonce'd GET action URL.
	 *
	 * @param string $action Action.
	 * @return string
	 */
	private function action_url( $action ) {
		return wp_nonce_url(
			add_query_arg( array( 'page' => 'cart-rescue-tools', 'cr_action' => $action ), admin_url( 'admin.php' ) ),
			'cr_tools'
		);
	}

	/**
	 * Handle GET/POST tool actions.
	 *
	 * @return void
	 */
	private function handle_actions() {
		$action = '';
		if ( isset( $_REQUEST['cr_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			check_admin_referer( 'cr_tools' );
			if ( ! current_user_can( Menu::CAP ) ) {
				return;
			}
			$action = sanitize_key( wp_unslash( $_REQUEST['cr_action'] ) );
		}
		if ( ! $action ) {
			return;
		}

		switch ( $action ) {
			case 'export_carts':
				$this->export_carts();
				break;
			case 'export_products':
				$this->export_products();
				break;
			case 'run_detect':
				( new Jobs() )->detect_abandoned();
				$this->notice( __( 'Abandonment detector ran.', 'cart-rescue' ) );
				break;
			case 'run_queue':
				( new Dispatcher() )->process();
				$this->notice( __( 'Email queue processed.', 'cart-rescue' ) );
				break;
			case 'import_dry':
				$counts = ( new Importer() )->dry_run();
				$this->notice( sprintf( __( 'Dry run: %1$d carts, %2$d templates, %3$d unsubscribes found.', 'cart-rescue' ), $counts['carts'], $counts['templates'], $counts['unsubscribes'] ) );
				break;
			case 'import_run':
				( new Importer() )->run();
				$this->notice( __( 'Import started. It will process in the background.', 'cart-rescue' ) );
				break;
			case 'reset_carts':
			case 'reset_logs':
				$confirm = isset( $_POST['cr_confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['cr_confirm'] ) ) : '';
				if ( 'DELETE' !== $confirm ) {
					$this->notice( __( 'Type DELETE to confirm.', 'cart-rescue' ), 'error' );
					return;
				}
				global $wpdb;
				if ( 'reset_carts' === $action ) {
					$wpdb->query( 'TRUNCATE TABLE ' . cr_table( 'carts' ) ); // phpcs:ignore WordPress.DB
					$wpdb->query( 'TRUNCATE TABLE ' . cr_table( 'product_stats' ) ); // phpcs:ignore WordPress.DB
					$this->notice( __( 'All carts deleted.', 'cart-rescue' ) );
				} else {
					$wpdb->query( 'TRUNCATE TABLE ' . cr_table( 'email_log' ) ); // phpcs:ignore WordPress.DB
					$this->notice( __( 'All email logs deleted.', 'cart-rescue' ) );
				}
				break;
		}
	}

	/**
	 * Stream a CSV of carts (respects current filters passed in query).
	 *
	 * @return void
	 */
	private function export_carts() {
		$args = array(
			'status'   => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all',
			'per_page' => 100000,
			'offset'   => 0,
		);
		$rows = cr_carts()->query( $args );

		$this->send_csv_headers( 'cart-rescue-carts.csv' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'ID', 'Email', 'First name', 'Last name', 'Status', 'Items', 'Total', 'Currency', 'Emails sent', 'Created', 'Updated' ) );
		foreach ( $rows as $r ) {
			fputcsv(
				$out,
				array_map(
					array( $this, 'csv_safe' ),
					array( $r->id, $r->email, $r->first_name, $r->last_name, $r->status, $r->cart_item_count, $r->cart_total, $r->currency, $r->emails_sent, $r->created_at, $r->updated_at )
				)
			);
		}
		fclose( $out ); // phpcs:ignore
		exit;
	}

	/**
	 * Stream the product report CSV.
	 *
	 * @return void
	 */
	private function export_products() {
		$range = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30d';
		list( $from, $to ) = DashboardPage::range_bounds( $range );
		$rows = ( new \CartRescue\Data\StatsRepository() )->product_report( $from, $to, 'value_abandoned', 'DESC', 100000, 0 );

		$this->send_csv_headers( 'cart-rescue-products.csv' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'Product ID', 'Product', 'Times abandoned', 'Qty abandoned', 'Value abandoned', 'Times recovered', 'Qty recovered', 'Value recovered' ) );
		foreach ( $rows as $r ) {
			$product = wc_get_product( $r->product_id );
			fputcsv(
				$out,
				array_map(
					array( $this, 'csv_safe' ),
					array( $r->product_id, $product ? $product->get_name() : '', $r->times_abandoned, $r->qty_abandoned, $r->value_abandoned, $r->times_recovered, $r->qty_recovered, $r->value_recovered )
				)
			);
		}
		fclose( $out ); // phpcs:ignore
		exit;
	}

	/**
	 * Prevent CSV injection.
	 *
	 * @param mixed $value Cell.
	 * @return mixed
	 */
	private function csv_safe( $value ) {
		if ( is_string( $value ) && '' !== $value && in_array( $value[0], array( '=', '+', '-', '@' ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Send CSV download headers.
	 *
	 * @param string $filename Filename.
	 * @return void
	 */
	private function send_csv_headers( $filename ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
	}

	/**
	 * Queue an admin notice.
	 *
	 * @param string $message Message.
	 * @param string $type    success|error.
	 * @return void
	 */
	private function notice( $message, $type = 'success' ) {
		$this->notices[] = array( $message, $type );
	}
}
