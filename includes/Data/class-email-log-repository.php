<?php
/**
 * Data access for the cr_email_log table. Doubles as the send queue.
 *
 * @package CartRescue
 */

namespace CartRescue\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Email log / queue CRUD.
 */
class EmailLogRepository {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public function table() {
		return cr_table( 'email_log' );
	}

	/**
	 * Schedule an email for a cart+template if not already scheduled/sent.
	 *
	 * @param int    $cart_id      Cart ID.
	 * @param int    $template_id  Template ID.
	 * @param string $email        Recipient email.
	 * @param string $subject      Subject (pre-merge, for reference).
	 * @param string $scheduled_at MySQL UTC datetime.
	 * @return int Insert ID or 0 when a duplicate exists.
	 */
	public function schedule( $cart_id, $template_id, $email, $subject, $scheduled_at ) {
		global $wpdb;

		// Uniqueness guard: no existing non-cancelled row for this pair.
		$exists = $wpdb->get_var( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT id FROM {$this->table()} WHERE cart_id = %d AND template_id = %d AND status != 'cancelled' LIMIT 1",
				(int) $cart_id,
				(int) $template_id
			)
		);
		if ( $exists ) {
			return 0;
		}

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB
			$this->table(),
			array(
				'cart_id'        => (int) $cart_id,
				'template_id'    => (int) $template_id,
				'email'          => $email,
				'tracking_token' => cr_generate_token(),
				'subject'        => $subject,
				'status'         => 'scheduled',
				'scheduled_at'   => $scheduled_at,
				'created_at'     => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Rows due to send now.
	 *
	 * @param int $limit Batch size.
	 * @return object[]
	 */
	public function get_due( $limit = 25 ) {
		global $wpdb;
		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT * FROM {$this->table()} WHERE status = 'scheduled' AND scheduled_at <= UTC_TIMESTAMP() ORDER BY scheduled_at ASC LIMIT %d",
				(int) $limit
			)
		);
	}

	/**
	 * Get a row by ID.
	 *
	 * @param int $id ID.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Get a row by its tracking token (for pixel / recovery).
	 *
	 * @param string $token Tracking token.
	 * @return object|null
	 */
	public function get_by_token( $token ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE tracking_token = %s", $token ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * All log rows for a cart, newest first.
	 *
	 * @param int $cart_id Cart ID.
	 * @return object[]
	 */
	public function for_cart( $cart_id ) {
		global $wpdb;
		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare( "SELECT * FROM {$this->table()} WHERE cart_id = %d ORDER BY id ASC", (int) $cart_id )
		);
	}

	/**
	 * Update a log row.
	 *
	 * @param int   $id   ID.
	 * @param array $data Columns.
	 * @param array $fmt  Formats.
	 * @return bool
	 */
	public function update( $id, array $data, array $fmt = array() ) {
		global $wpdb;
		if ( empty( $fmt ) ) {
			$fmt = array_fill( 0, count( $data ), '%s' );
		}
		return false !== $wpdb->update( $this->table(), $data, array( 'id' => (int) $id ), $fmt, array( '%d' ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Mark a queued row as sent.
	 *
	 * @param int $id ID.
	 * @return void
	 */
	public function mark_sent( $id ) {
		$this->update(
			$id,
			array(
				'status'  => 'sent',
				'sent_at' => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Mark a row cancelled with a reason.
	 *
	 * @param int    $id     ID.
	 * @param string $reason Reason stored in error_message.
	 * @return void
	 */
	public function cancel( $id, $reason = '' ) {
		$this->update(
			$id,
			array(
				'status'        => 'cancelled',
				'error_message' => $reason,
			)
		);
	}

	/**
	 * Cancel all scheduled rows for a cart.
	 *
	 * @param int    $cart_id Cart ID.
	 * @param string $reason  Reason.
	 * @return int Rows affected.
	 */
	public function cancel_scheduled_for_cart( $cart_id, $reason = '' ) {
		global $wpdb;
		return (int) $wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"UPDATE {$this->table()} SET status = 'cancelled', error_message = %s WHERE cart_id = %d AND status = 'scheduled'",
				$reason,
				(int) $cart_id
			)
		);
	}

	/**
	 * Cancel all scheduled rows for an email address.
	 *
	 * @param string $email  Email.
	 * @param string $reason Reason.
	 * @return int Rows affected.
	 */
	public function cancel_scheduled_for_email( $email, $reason = '' ) {
		global $wpdb;
		return (int) $wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"UPDATE {$this->table()} SET status = 'cancelled', error_message = %s WHERE email = %s AND status = 'scheduled'",
				$reason,
				$email
			)
		);
	}

	/**
	 * Register a failed attempt; flip to failed after 3 tries.
	 *
	 * @param object $row   Log row.
	 * @param string $error Error message.
	 * @return void
	 */
	public function register_failure( $row, $error ) {
		$attempts = (int) $row->attempts + 1;
		$status   = $attempts >= 3 ? 'failed' : 'scheduled';
		// Backoff: push scheduled_at forward on retry.
		$data = array(
			'attempts'      => $attempts,
			'status'        => $status,
			'error_message' => $error,
		);
		$fmt = array( '%d', '%s', '%s' );
		if ( 'scheduled' === $status ) {
			$minutes                = pow( 5, $attempts ); // 5, 25 minutes.
			$data['scheduled_at']   = gmdate( 'Y-m-d H:i:s', time() + $minutes * MINUTE_IN_SECONDS );
			$fmt[]                  = '%s';
		}
		$this->update( $row->id, $data, $fmt );
	}

	/**
	 * Count how many emails were sent since a UTC datetime (for daily cap).
	 *
	 * @param string $since_utc MySQL UTC datetime.
	 * @return int
	 */
	public function count_sent_since( $since_utc ) {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB
			$wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE status = 'sent' AND sent_at >= %s", $since_utc )
		);
	}

	/**
	 * Whether any email was ever sent for a cart.
	 *
	 * @param int $cart_id Cart ID.
	 * @return bool
	 */
	public function any_sent_for_cart( $cart_id ) {
		global $wpdb;
		$n = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB
			$wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE cart_id = %d AND status = 'sent'", (int) $cart_id )
		);
		return $n > 0;
	}

	/**
	 * Carts whose entire sequence is sent and last send is older than N days.
	 *
	 * @param int $days  Lost-after days.
	 * @param int $limit Batch.
	 * @return int[] Cart IDs.
	 */
	public function carts_fully_sent_before( $days, $limit = 100 ) {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col( // phpcs:ignore WordPress.DB
				$wpdb->prepare(
					"SELECT cart_id FROM {$this->table()}
					 GROUP BY cart_id
					 HAVING SUM( status = 'scheduled' ) = 0
					   AND SUM( status = 'sent' ) > 0
					   AND MAX( sent_at ) < ( UTC_TIMESTAMP() - INTERVAL %d DAY )
					 LIMIT %d",
					(int) $days,
					(int) $limit
				)
			)
		);
	}
}
