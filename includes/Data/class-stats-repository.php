<?php
/**
 * Aggregate statistics and the product-stats rollup table.
 *
 * @package CartRescue
 */

namespace CartRescue\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard numbers, template performance, product report.
 */
class StatsRepository {

	/**
	 * Carts table.
	 *
	 * @return string
	 */
	private function carts() {
		return cr_table( 'carts' );
	}

	/**
	 * Email log table.
	 *
	 * @return string
	 */
	private function logs() {
		return cr_table( 'email_log' );
	}

	/**
	 * Product stats table.
	 *
	 * @return string
	 */
	private function pstats() {
		return cr_table( 'product_stats' );
	}

	/**
	 * Headline dashboard stats for a UTC date window. Cached 5 minutes.
	 *
	 * @param string $from MySQL UTC datetime.
	 * @param string $to   MySQL UTC datetime.
	 * @return array
	 */
	public function overview( $from, $to ) {
		$cache_key = 'cr_overview_' . md5( $from . '|' . $to );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$c = $this->carts();
		$l = $this->logs();

		$abandoned = $wpdb->get_row( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, COALESCE(SUM(cart_total),0) AS v FROM {$c}
				 WHERE status IN ('abandoned','recovered','lost') AND abandoned_at BETWEEN %s AND %s",
				$from,
				$to
			)
		);
		$recovered = $wpdb->get_row( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, COALESCE(SUM(recovered_total),0) AS v FROM {$c}
				 WHERE status = 'recovered' AND recovered_at BETWEEN %s AND %s",
				$from,
				$to
			)
		);
		$emails = $wpdb->get_row( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT
					SUM( status = 'sent' ) AS sent,
					SUM( opened_at IS NOT NULL ) AS opened,
					SUM( clicked_at IS NOT NULL ) AS clicked
				 FROM {$l} WHERE sent_at BETWEEN %s AND %s",
				$from,
				$to
			)
		);

		$ab_n    = (int) ( $abandoned->n ?? 0 );
		$rec_n   = (int) ( $recovered->n ?? 0 );
		$sent    = (int) ( $emails->sent ?? 0 );
		$opened  = (int) ( $emails->opened ?? 0 );
		$clicked = (int) ( $emails->clicked ?? 0 );

		$data = array(
			'abandoned_count' => $ab_n,
			'abandoned_value' => (float) ( $abandoned->v ?? 0 ),
			'recovered_count' => $rec_n,
			'recovered_value' => (float) ( $recovered->v ?? 0 ),
			'recovery_rate'   => $ab_n > 0 ? round( $rec_n / $ab_n * 100, 1 ) : 0.0,
			'emails_sent'     => $sent,
			'open_rate'       => $sent > 0 ? round( $opened / $sent * 100, 1 ) : 0.0,
			'click_rate'      => $sent > 0 ? round( $clicked / $sent * 100, 1 ) : 0.0,
		);

		set_transient( $cache_key, $data, 5 * MINUTE_IN_SECONDS );
		return $data;
	}

	/**
	 * Daily abandoned vs recovered series for the chart.
	 *
	 * @param string $from UTC datetime.
	 * @param string $to   UTC datetime.
	 * @return array [ labels[], abandoned[], recovered[] ]
	 */
	public function daily_series( $from, $to ) {
		global $wpdb;
		$c = $this->carts();

		$ab = $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT DATE(abandoned_at) AS d, COUNT(*) AS n FROM {$c}
				 WHERE abandoned_at BETWEEN %s AND %s GROUP BY DATE(abandoned_at)",
				$from,
				$to
			),
			OBJECT_K
		);
		$rec = $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT DATE(recovered_at) AS d, COUNT(*) AS n FROM {$c}
				 WHERE status='recovered' AND recovered_at BETWEEN %s AND %s GROUP BY DATE(recovered_at)",
				$from,
				$to
			),
			OBJECT_K
		);

		$labels = array();
		$a      = array();
		$r      = array();
		$start  = strtotime( $from );
		$end    = strtotime( $to );
		for ( $t = $start; $t <= $end; $t += DAY_IN_SECONDS ) {
			$key      = gmdate( 'Y-m-d', $t );
			$labels[] = $key;
			$a[]      = isset( $ab[ $key ] ) ? (int) $ab[ $key ]->n : 0;
			$r[]      = isset( $rec[ $key ] ) ? (int) $rec[ $key ]->n : 0;
		}
		return array(
			'labels'    => $labels,
			'abandoned' => $a,
			'recovered' => $r,
		);
	}

	/**
	 * Per-template performance table.
	 *
	 * @param string $from UTC datetime.
	 * @param string $to   UTC datetime.
	 * @return object[]
	 */
	public function template_performance( $from, $to ) {
		global $wpdb;
		$l = $this->logs();
		$t = cr_table( 'templates' );
		$c = $this->carts();

		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT
					tpl.id, tpl.name,
					SUM( lg.status = 'sent' ) AS sent,
					SUM( lg.opened_at IS NOT NULL ) AS opened,
					SUM( lg.clicked_at IS NOT NULL ) AS clicked,
					SUM( ct.status = 'recovered' AND lg.status = 'sent' ) AS recovered,
					COALESCE( SUM( CASE WHEN ct.status = 'recovered' AND lg.status='sent' THEN ct.recovered_total ELSE 0 END ), 0 ) AS revenue
				 FROM {$t} tpl
				 LEFT JOIN {$l} lg ON lg.template_id = tpl.id AND lg.sent_at BETWEEN %s AND %s
				 LEFT JOIN {$c} ct ON ct.id = lg.cart_id
				 GROUP BY tpl.id, tpl.name
				 ORDER BY tpl.sort_order ASC",
				$from,
				$to
			)
		);
	}

	/**
	 * Recent recoveries list.
	 *
	 * @param int $limit Rows.
	 * @return object[]
	 */
	public function recent_recoveries( $limit = 10 ) {
		global $wpdb;
		$c = $this->carts();
		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT id, email, first_name, last_name, recovered_total, currency, order_id, recovered_at
				 FROM {$c} WHERE status = 'recovered' ORDER BY recovered_at DESC LIMIT %d",
				(int) $limit
			)
		);
	}

	// --- Product stats rollup -------------------------------------------

	/**
	 * Record product rows for a cart when it becomes abandoned.
	 *
	 * @param int   $cart_id Cart ID.
	 * @param array $items   Normalized cart items.
	 * @return void
	 */
	public function record_products( $cart_id, array $items ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		// Clear any stale rows for this cart first (idempotent).
		$wpdb->delete( $this->pstats(), array( 'cart_id' => (int) $cart_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB

		foreach ( $items as $item ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB
				$this->pstats(),
				array(
					'cart_id'      => (int) $cart_id,
					'product_id'   => (int) ( $item['product_id'] ?? 0 ),
					'variation_id' => (int) ( $item['variation_id'] ?? 0 ),
					'quantity'     => (int) ( $item['quantity'] ?? 0 ),
					'line_total'   => (float) ( $item['line_total'] ?? 0 ),
					'status'       => 'abandoned',
					'recorded_at'  => $now,
				),
				array( '%d', '%d', '%d', '%d', '%f', '%s', '%s' )
			);
		}
	}

	/**
	 * Flip product rows for a cart to a new status (e.g. recovered).
	 *
	 * @param int    $cart_id Cart ID.
	 * @param string $status  New status.
	 * @return void
	 */
	public function update_product_status( $cart_id, $status ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB
			$this->pstats(),
			array( 'status' => $status ),
			array( 'cart_id' => (int) $cart_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Product report rows for a date window.
	 *
	 * @param string $from    UTC datetime.
	 * @param string $to      UTC datetime.
	 * @param string $orderby Column.
	 * @param string $order   ASC|DESC.
	 * @param int    $limit   Rows.
	 * @param int    $offset  Offset.
	 * @return object[]
	 */
	public function product_report( $from, $to, $orderby = 'value_abandoned', $order = 'DESC', $limit = 20, $offset = 0 ) {
		global $wpdb;
		$p = $this->pstats();

		$allowed = array( 'times_abandoned', 'qty_abandoned', 'value_abandoned', 'times_recovered', 'qty_recovered', 'value_recovered' );
		if ( ! in_array( $orderby, $allowed, true ) ) {
			$orderby = 'value_abandoned';
		}
		$order = ( 'ASC' === strtoupper( $order ) ) ? 'ASC' : 'DESC';

		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT
					product_id,
					COUNT(DISTINCT cart_id) AS times_abandoned,
					SUM(quantity) AS qty_abandoned,
					SUM(line_total) AS value_abandoned,
					COUNT(DISTINCT CASE WHEN status='recovered' THEN cart_id END) AS times_recovered,
					SUM(CASE WHEN status='recovered' THEN quantity ELSE 0 END) AS qty_recovered,
					SUM(CASE WHEN status='recovered' THEN line_total ELSE 0 END) AS value_recovered
				 FROM {$p}
				 WHERE recorded_at BETWEEN %s AND %s
				 GROUP BY product_id
				 ORDER BY {$orderby} {$order}
				 LIMIT %d OFFSET %d",
				$from,
				$to,
				(int) $limit,
				(int) $offset
			)
		);
	}

	/**
	 * Count distinct products in the report window.
	 *
	 * @param string $from UTC datetime.
	 * @param string $to   UTC datetime.
	 * @return int
	 */
	public function product_report_count( $from, $to ) {
		global $wpdb;
		$p = $this->pstats();
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB
			$wpdb->prepare( "SELECT COUNT(DISTINCT product_id) FROM {$p} WHERE recorded_at BETWEEN %s AND %s", $from, $to )
		);
	}

	/**
	 * Top abandoned products for the dashboard.
	 *
	 * @param string $from  UTC datetime.
	 * @param string $to    UTC datetime.
	 * @param int    $limit Rows.
	 * @return object[]
	 */
	public function top_abandoned_products( $from, $to, $limit = 5 ) {
		return $this->product_report( $from, $to, 'value_abandoned', 'DESC', $limit, 0 );
	}

	/**
	 * Bust cached aggregates (called on recovery events).
	 *
	 * @return void
	 */
	public function bust_cache() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_cr_overview_%' OR option_name LIKE '_transient_timeout_cr_overview_%'" ); // phpcs:ignore WordPress.DB
	}
}
