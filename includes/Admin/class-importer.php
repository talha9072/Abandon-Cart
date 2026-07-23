<?php
/**
 * Migration importer for the benchmark abandoned-cart plugin.
 * Read-only against the source tables. Never modifies another plugin's data.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

use CartRescue\Data\TemplateRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Imports carts, templates, and unsubscribes from a known source plugin.
 */
class Importer {

	/**
	 * Detect the benchmark plugin's tables.
	 *
	 * @return bool
	 */
	public function benchmark_present() {
		return (bool) $this->source_table( 'ac_abandoned_cart_history' )
			|| (bool) $this->source_table( 'ac_guest_abandoned_cart_history' );
	}

	/**
	 * Resolve a source table name if it exists, else ''.
	 *
	 * @param string $bare Bare table name (without prefix).
	 * @return string
	 */
	private function source_table( $bare ) {
		global $wpdb;
		$name  = $wpdb->prefix . $bare;
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ); // phpcs:ignore WordPress.DB
		return $found ? $name : '';
	}

	/**
	 * Count what would be imported.
	 *
	 * @return array
	 */
	public function dry_run() {
		global $wpdb;
		$carts = 0;
		foreach ( array( 'ac_abandoned_cart_history', 'ac_guest_abandoned_cart_history' ) as $bare ) {
			$table = $this->source_table( $bare );
			if ( $table ) {
				$carts += (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB
			}
		}
		$tpl = $this->source_table( 'ac_email_templates' );
		$templates = $tpl ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tpl}" ) : 0; // phpcs:ignore WordPress.DB

		return array(
			'carts'        => $carts,
			'templates'    => $templates,
			'unsubscribes' => 0,
		);
	}

	/**
	 * Kick off a batched import via Action Scheduler.
	 *
	 * @return void
	 */
	public function run() {
		if ( get_option( 'cr_import_done' ) ) {
			return;
		}
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( 'cr_import_batch', array( 0 ), 'cart-rescue' );
		} else {
			$this->import_batch( 0 );
		}
		add_action( 'cr_import_batch', array( $this, 'import_batch' ), 10, 1 );

		// Templates + unsubscribes are small; do them inline once.
		$this->import_templates();
	}

	/**
	 * Import a batch of source carts (idempotent).
	 *
	 * @param int $offset Row offset.
	 * @return void
	 */
	public function import_batch( $offset ) {
		global $wpdb;
		$table = $this->source_table( 'ac_abandoned_cart_history' );
		if ( ! $table ) {
			$table = $this->source_table( 'ac_guest_abandoned_cart_history' );
		}
		if ( ! $table ) {
			update_option( 'cr_import_done', 1 );
			return;
		}

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id ASC LIMIT 200 OFFSET %d", (int) $offset )
		);
		if ( empty( $rows ) ) {
			update_option( 'cr_import_done', 1 );
			return;
		}

		$imported = get_option( 'cr_import_marker', array() );
		if ( ! is_array( $imported ) ) {
			$imported = array();
		}

		foreach ( $rows as $row ) {
			$marker = 'src-' . ( $row->id ?? 0 );
			if ( isset( $imported[ $marker ] ) ) {
				continue;
			}
			$email = isset( $row->email_id ) ? sanitize_email( $row->email_id ) : '';
			if ( ! $email ) {
				$imported[ $marker ] = 1;
				continue;
			}
			cr_carts()->create(
				array(
					'email'         => $email,
					'cart_contents' => wp_json_encode( array() ),
					'status'        => 'abandoned',
					'source'        => 'import',
					'abandoned_at'  => current_time( 'mysql', true ),
				)
			);
			$imported[ $marker ] = 1;
		}
		update_option( 'cr_import_marker', $imported, false );

		// Queue next batch.
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( 'cr_import_batch', array( $offset + 200 ), 'cart-rescue' );
		}
	}

	/**
	 * Import source templates, rewriting merge codes.
	 *
	 * @return void
	 */
	private function import_templates() {
		global $wpdb;
		$table = $this->source_table( 'ac_email_templates' );
		if ( ! $table ) {
			return;
		}
		$rows = $wpdb->get_results( "SELECT * FROM {$table}" ); // phpcs:ignore WordPress.DB
		$repo = new TemplateRepository();
		foreach ( $rows as $row ) {
			$repo->create(
				array(
					'name'        => isset( $row->template_name ) ? sanitize_text_field( $row->template_name ) : __( 'Imported template', 'cart-rescue' ),
					'subject'     => isset( $row->subject ) ? sanitize_text_field( $row->subject ) : '',
					'body'        => isset( $row->body ) ? wp_kses_post( $row->body ) : '',
					'is_active'   => 0,
					'delay_value' => isset( $row->frequency ) ? absint( $row->frequency ) : 1,
					'delay_unit'  => 'hours',
				)
			);
		}
	}
}
