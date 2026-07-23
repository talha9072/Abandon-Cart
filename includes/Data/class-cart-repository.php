<?php
/**
 * Data access for the cr_carts table.
 *
 * @package CartRescue
 */

namespace CartRescue\Data;

defined( 'ABSPATH' ) || exit;

/**
 * All reads/writes for abandoned cart rows. Every query is prepared.
 */
class CartRepository {

	/**
	 * Fully-qualified table name.
	 *
	 * @return string
	 */
	public function table() {
		return cr_table( 'carts' );
	}

	/**
	 * Columns that are safe/expected on the row.
	 *
	 * @return string[]
	 */
	private function columns() {
		return array(
			'session_key', 'recovery_token', 'user_id', 'email', 'phone',
			'first_name', 'last_name', 'cart_contents', 'cart_item_count',
			'cart_total', 'currency', 'applied_coupons', 'billing_fields',
			'shipping_fields', 'status', 'order_id', 'recovered_total',
			'emails_sent', 'unsubscribed', 'consent', 'language', 'ip_address',
			'source', 'bot_score', 'bot_reasons', 'created_at', 'updated_at',
			'abandoned_at', 'recovered_at',
		);
	}

	/**
	 * Format specifiers matched to columns for $wpdb.
	 *
	 * @param array $data Assoc data keyed by column.
	 * @return array [ filtered_data, formats ]
	 */
	private function prepare_row( array $data ) {
		$int_cols   = array( 'user_id', 'cart_item_count', 'order_id', 'emails_sent', 'unsubscribed', 'consent', 'bot_score' );
		$float_cols = array( 'cart_total', 'recovered_total' );
		$out        = array();
		$formats     = array();
		foreach ( $data as $key => $value ) {
			if ( ! in_array( $key, $this->columns(), true ) ) {
				continue;
			}
			$out[ $key ] = $value;
			if ( in_array( $key, $int_cols, true ) ) {
				$formats[] = '%d';
			} elseif ( in_array( $key, $float_cols, true ) ) {
				$formats[] = '%f';
			} else {
				$formats[] = '%s';
			}
		}
		return array( $out, $formats );
	}

	/**
	 * Insert a new cart row. Auto-fills tokens and timestamps.
	 *
	 * @param array $data Column data.
	 * @return int Insert ID or 0.
	 */
	public function create( array $data ) {
		global $wpdb;
		$now = current_time( 'mysql', true );

		$data = wp_parse_args(
			$data,
			array(
				'session_key'    => '',
				'recovery_token' => cr_generate_token(),
				'status'         => 'active',
				'created_at'     => $now,
				'updated_at'     => $now,
			)
		);
		if ( empty( $data['recovery_token'] ) ) {
			$data['recovery_token'] = cr_generate_token();
		}

		list( $row, $formats ) = $this->prepare_row( $data );
		$ok = $wpdb->insert( $this->table(), $row, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Update a cart row by ID.
	 *
	 * @param int   $id   Cart ID.
	 * @param array $data Columns to change.
	 * @return bool
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		$data['updated_at'] = isset( $data['updated_at'] ) ? $data['updated_at'] : current_time( 'mysql', true );
		list( $row, $formats ) = $this->prepare_row( $data );
		if ( empty( $row ) ) {
			return false;
		}
		$result = $wpdb->update( $this->table(), $row, array( 'id' => (int) $id ), $formats, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $result;
	}

	/**
	 * Get a single row by ID.
	 *
	 * @param int $id Cart ID.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Find a row by recovery token (unique).
	 *
	 * @param string $token Recovery token.
	 * @return object|null
	 */
	public function get_by_token( $token ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE recovery_token = %s", $token ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Find the live (active/abandoned) row for a session or user.
	 *
	 * @param int    $user_id     User ID (0 for guest).
	 * @param string $session_key Session key cookie value.
	 * @return object|null
	 */
	public function find_live( $user_id, $session_key ) {
		global $wpdb;
		$statuses = "('active','abandoned')";
		if ( $user_id > 0 ) {
			return $wpdb->get_row( // phpcs:ignore WordPress.DB
				$wpdb->prepare(
					"SELECT * FROM {$this->table()} WHERE user_id = %d AND status IN {$statuses} ORDER BY id DESC LIMIT 1",
					(int) $user_id
				)
			);
		}
		if ( '' === $session_key ) {
			return null;
		}
		return $wpdb->get_row( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT * FROM {$this->table()} WHERE session_key = %s AND user_id = 0 AND status IN {$statuses} ORDER BY id DESC LIMIT 1",
				$session_key
			)
		);
	}

	/**
	 * Carts eligible to be flagged abandoned.
	 *
	 * @param int $cutoff_minutes Idle minutes.
	 * @param int $limit          Batch size.
	 * @return object[]
	 */
	public function get_abandonable( $cutoff_minutes, $limit = 100 ) {
		global $wpdb;
		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT * FROM {$this->table()}
				 WHERE status = 'active' AND email != '' AND unsubscribed = 0
				 AND updated_at < ( UTC_TIMESTAMP() - INTERVAL %d MINUTE )
				 ORDER BY updated_at ASC LIMIT %d",
				(int) $cutoff_minutes,
				(int) $limit
			)
		);
	}

	/**
	 * The most recent abandoned/active cart for an email address.
	 *
	 * @param string $email Email.
	 * @return object|null
	 */
	public function get_latest_by_email( $email ) {
		global $wpdb;
		return $wpdb->get_row( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT * FROM {$this->table()} WHERE email = %s AND status IN ('active','abandoned') ORDER BY id DESC LIMIT 1",
				$email
			)
		);
	}

	/**
	 * Mark a cart with a new status plus optional extra columns.
	 *
	 * @param int    $id     Cart ID.
	 * @param string $status New status.
	 * @param array  $extra  Extra columns.
	 * @return bool
	 */
	public function set_status( $id, $status, array $extra = array() ) {
		$extra['status'] = $status;
		return $this->update( $id, $extra );
	}

	/**
	 * Delete a cart row (and cascade product stats + logs).
	 *
	 * @param int $id Cart ID.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;
		$id = (int) $id;
		$wpdb->delete( cr_table( 'product_stats' ), array( 'cart_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		$wpdb->delete( cr_table( 'email_log' ), array( 'cart_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		$deleted = $wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		return (bool) $deleted;
	}

	/**
	 * Unsubscribe every row matching an email.
	 *
	 * @param string $email Email.
	 * @return int Rows affected.
	 */
	public function unsubscribe_email( $email ) {
		global $wpdb;
		return (int) $wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare( "UPDATE {$this->table()} SET unsubscribed = 1 WHERE email = %s", $email )
		);
	}

	/**
	 * Re-subscribe every row matching an email (undo).
	 *
	 * @param string $email Email.
	 * @return int Rows affected.
	 */
	public function resubscribe_email( $email ) {
		global $wpdb;
		return (int) $wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare( "UPDATE {$this->table()} SET unsubscribed = 0 WHERE email = %s", $email )
		);
	}

	/**
	 * Query rows for the admin list table with filters.
	 *
	 * @param array $args Query args: status, search, orderby, order, per_page, offset, min_total, max_total, date_from, date_to.
	 * @return object[]
	 */
	public function query( array $args ) {
		global $wpdb;
		list( $where, $params ) = $this->build_where( $args );

		$orderby = isset( $args['orderby'] ) ? $args['orderby'] : 'updated_at';
		$allowed = array( 'updated_at', 'cart_total', 'emails_sent', 'created_at', 'id' );
		if ( ! in_array( $orderby, $allowed, true ) ) {
			$orderby = 'updated_at';
		}
		$order = ( isset( $args['order'] ) && 'asc' === strtolower( $args['order'] ) ) ? 'ASC' : 'DESC';

		$per_page = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 20;
		$offset   = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;

		$sql      = "SELECT * FROM {$this->table()} WHERE {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
		$params[] = $per_page;
		$params[] = $offset;

		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Count rows matching the same filters.
	 *
	 * @param array $args Query args.
	 * @return int
	 */
	public function count_query( array $args ) {
		global $wpdb;
		list( $where, $params ) = $this->build_where( $args );
		$sql = "SELECT COUNT(*) FROM {$this->table()} WHERE {$where}";
		if ( empty( $params ) ) {
			return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB
		}
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Build a WHERE clause and param list from filter args.
	 *
	 * @param array $args Filters.
	 * @return array [ where_sql, params ]
	 */
	private function build_where( array $args ) {
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['status'] ) && 'all' !== $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( isset( $args['exclude_bots'] ) && $args['exclude_bots'] ) {
			$where[] = "status != 'ignored'";
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $GLOBALS['wpdb']->esc_like( $args['search'] ) . '%';
			$where[]  = '( email LIKE %s OR first_name LIKE %s OR last_name LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		if ( isset( $args['min_total'] ) && '' !== $args['min_total'] ) {
			$where[]  = 'cart_total >= %f';
			$params[] = (float) $args['min_total'];
		}
		if ( isset( $args['max_total'] ) && '' !== $args['max_total'] ) {
			$where[]  = 'cart_total <= %f';
			$params[] = (float) $args['max_total'];
		}
		if ( ! empty( $args['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = $args['date_from'];
		}
		if ( ! empty( $args['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = $args['date_to'];
		}

		return array( implode( ' AND ', $where ), $params );
	}

	/**
	 * Delete rows older than a cutoff in given statuses (retention).
	 *
	 * @param int      $days     Age in days.
	 * @param string[] $statuses Statuses to purge.
	 * @return int Rows deleted.
	 */
	public function purge_old( $days, array $statuses ) {
		global $wpdb;
		if ( empty( $statuses ) ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$params       = array_merge( $statuses, array( (int) $days ) );

		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT id FROM {$this->table()} WHERE status IN ({$placeholders}) AND updated_at < ( UTC_TIMESTAMP() - INTERVAL %d DAY ) LIMIT 500",
				$params
			)
		);
		$count = 0;
		foreach ( $ids as $id ) {
			if ( $this->delete( $id ) ) {
				$count++;
			}
		}
		return $count;
	}
}
