<?php
/**
 * Data access for the cr_templates table.
 *
 * @package CartRescue
 */

namespace CartRescue\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Email template CRUD.
 */
class TemplateRepository {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public function table() {
		return cr_table( 'templates' );
	}

	/**
	 * Whitelisted columns with formats.
	 *
	 * @return array
	 */
	private function schema() {
		return array(
			'name'               => '%s',
			'subject'            => '%s',
			'preheader'          => '%s',
			'body'               => '%s',
			'delay_value'        => '%d',
			'delay_unit'         => '%s',
			'is_active'          => '%d',
			'coupon_mode'        => '%s',
			'coupon_code'        => '%s',
			'discount_type'      => '%s',
			'discount_amount'    => '%f',
			'coupon_expiry_days' => '%d',
			'free_shipping'      => '%d',
			'min_cart_total'     => '%f',
			'max_cart_total'     => '%f',
			'sort_order'         => '%d',
			'created_at'         => '%s',
			'updated_at'         => '%s',
		);
	}

	/**
	 * Split assoc data into a filtered row + format list.
	 *
	 * @param array $data Input.
	 * @return array [ row, formats ]
	 */
	private function filter( array $data ) {
		$schema  = $this->schema();
		$row     = array();
		$formats = array();
		foreach ( $schema as $col => $fmt ) {
			if ( array_key_exists( $col, $data ) ) {
				$row[ $col ] = $data[ $col ];
				$formats[]   = $fmt;
			}
		}
		return array( $row, $formats );
	}

	/**
	 * Create a template.
	 *
	 * @param array $data Data.
	 * @return int Insert ID.
	 */
	public function create( array $data ) {
		global $wpdb;
		$now  = current_time( 'mysql', true );
		$data = wp_parse_args(
			$data,
			array(
				'created_at' => $now,
				'updated_at' => $now,
				'is_active'  => 1,
			)
		);
		list( $row, $formats ) = $this->filter( $data );
		$ok = $wpdb->insert( $this->table(), $row, $formats ); // phpcs:ignore WordPress.DB
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Update a template.
	 *
	 * @param int   $id   ID.
	 * @param array $data Data.
	 * @return bool
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		$data['updated_at']    = current_time( 'mysql', true );
		list( $row, $formats ) = $this->filter( $data );
		if ( empty( $row ) ) {
			return false;
		}
		return false !== $wpdb->update( $this->table(), $row, array( 'id' => (int) $id ), $formats, array( '%d' ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Get one template.
	 *
	 * @param int $id ID.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Delete a template.
	 *
	 * @param int $id ID.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( $this->table(), array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * All templates ordered by sort_order.
	 *
	 * @param bool $active_only Only active.
	 * @return object[]
	 */
	public function all( $active_only = false ) {
		global $wpdb;
		if ( $active_only ) {
			return $wpdb->get_results( "SELECT * FROM {$this->table()} WHERE is_active = 1 ORDER BY sort_order ASC, id ASC" ); // phpcs:ignore WordPress.DB
		}
		return $wpdb->get_results( "SELECT * FROM {$this->table()} ORDER BY sort_order ASC, id ASC" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Count templates.
	 *
	 * @return int
	 */
	public function count() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table()}" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Persist a new sort order from an ordered list of IDs.
	 *
	 * @param int[] $ordered_ids IDs in display order.
	 * @return void
	 */
	public function reorder( array $ordered_ids ) {
		global $wpdb;
		$position = 0;
		foreach ( $ordered_ids as $id ) {
			$wpdb->update( $this->table(), array( 'sort_order' => $position ), array( 'id' => (int) $id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB
			$position++;
		}
	}
}
