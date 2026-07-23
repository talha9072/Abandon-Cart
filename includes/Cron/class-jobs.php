<?php
/**
 * Action Scheduler job registration and handlers.
 *
 * @package CartRescue
 */

namespace CartRescue\Cron;

use CartRescue\Settings;
use CartRescue\Emails\Scheduler;
use CartRescue\Emails\CouponGenerator;
use CartRescue\Data\StatsRepository;
use CartRescue\Data\EmailLogRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Registers recurring jobs and implements their handlers.
 */
class Jobs {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( __CLASS__, 'schedule_recurring' ), 20 );

		add_action( 'cr_detect_abandoned', array( $this, 'detect_abandoned' ) );
		add_action( 'cr_mark_lost', array( $this, 'mark_lost' ) );
		add_action( 'cr_cleanup_coupons', array( $this, 'cleanup_coupons' ) );
		add_action( 'cr_cleanup_data', array( $this, 'cleanup_data' ) );
	}

	/**
	 * Ensure recurring actions are scheduled (idempotent).
	 *
	 * @return void
	 */
	public static function schedule_recurring() {
		if ( ! function_exists( 'as_schedule_recurring_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}
		$group = 'cart-rescue';
		$jobs  = array(
			'cr_detect_abandoned' => 5 * MINUTE_IN_SECONDS,
			'cr_process_queue'    => 5 * MINUTE_IN_SECONDS,
			'cr_mark_lost'        => HOUR_IN_SECONDS,
			'cr_cleanup_coupons'  => DAY_IN_SECONDS,
			'cr_cleanup_data'     => DAY_IN_SECONDS,
		);
		foreach ( $jobs as $hook => $interval ) {
			if ( ! as_has_scheduled_action( $hook, array(), $group ) ) {
				as_schedule_recurring_action( time() + 60, $interval, $hook, array(), $group );
			}
		}
	}

	/**
	 * Flip idle active carts to abandoned and queue their sequence.
	 *
	 * @return void
	 */
	public function detect_abandoned() {
		$cutoff = (int) apply_filters( 'cr_abandonment_cutoff_minutes', (int) Settings::get( 'cutoff_minutes', 60 ) );
		$carts  = cr_carts()->get_abandonable( $cutoff, 100 );
		if ( empty( $carts ) ) {
			return;
		}

		$scheduler = new Scheduler();
		$stats     = new StatsRepository();

		foreach ( $carts as $cart ) {
			cr_carts()->set_status(
				$cart->id,
				'abandoned',
				array( 'abandoned_at' => current_time( 'mysql', true ) )
			);
			$cart->status       = 'abandoned';
			$cart->abandoned_at = current_time( 'mysql', true );

			// Record product rollup.
			$items = json_decode( (string) $cart->cart_contents, true );
			if ( is_array( $items ) ) {
				$stats->record_products( (int) $cart->id, $items );
			}

			$scheduler->schedule_sequence( $cart );

			do_action( 'cr_cart_abandoned', (int) $cart->id, $cart );
		}

		// Refresh cached dashboard aggregates so new abandonments show at once.
		$stats->bust_cache();
	}

	/**
	 * Mark fully-sent, unconverted carts as lost.
	 *
	 * @return void
	 */
	public function mark_lost() {
		$days     = (int) Settings::get( 'lost_after_days', 30 );
		$log_repo = new EmailLogRepository();
		$cart_ids = $log_repo->carts_fully_sent_before( $days, 100 );

		foreach ( $cart_ids as $cart_id ) {
			$cart = cr_carts()->get( $cart_id );
			if ( $cart && 'abandoned' === $cart->status ) {
				cr_carts()->set_status( $cart_id, 'lost' );
				do_action( 'cr_cart_lost', (int) $cart_id );
			}
		}
	}

	/**
	 * Daily generated-coupon cleanup.
	 *
	 * @return void
	 */
	public function cleanup_coupons() {
		( new CouponGenerator() )->cleanup_expired();
	}

	/**
	 * Daily data-retention cleanup.
	 *
	 * @return void
	 */
	public function cleanup_data() {
		$days = (int) Settings::get( 'retention_days', 90 );
		if ( $days > 0 ) {
			cr_carts()->purge_old( $days, array( 'lost', 'completed' ) );
		}
	}
}
