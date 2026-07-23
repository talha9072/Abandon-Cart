<?php
/**
 * Drains the send queue, re-validating every row immediately before send.
 *
 * @package CartRescue
 */

namespace CartRescue\Emails;

use CartRescue\Settings;
use CartRescue\Logger;
use CartRescue\Data\TemplateRepository;
use CartRescue\Data\EmailLogRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Processes due emails. Never trusts the queue — re-validates each send.
 */
class Dispatcher {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'cr_process_queue', array( $this, 'process' ) );
	}

	/**
	 * Process the due queue.
	 *
	 * @return void
	 */
	public function process() {
		$batch = (int) apply_filters( 'cr_queue_batch_size', 25 );
		$log_repo = new EmailLogRepository();
		$tpl_repo = new TemplateRepository();
		$mailer   = new Mailer();
		$coupons  = new CouponGenerator();

		$rows = $log_repo->get_due( $batch );
		if ( empty( $rows ) ) {
			return;
		}

		// Daily send cap.
		$cap = (int) Settings::get( 'daily_send_cap', 0 );
		$sent_today = 0;
		if ( $cap > 0 ) {
			$since      = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
			$sent_today = $log_repo->count_sent_since( $since );
		}

		foreach ( $rows as $row ) {
			if ( $cap > 0 && $sent_today >= $cap ) {
				break; // Resume next run.
			}

			$cart = cr_carts()->get( $row->cart_id );

			// Re-validation gate.
			$reason = $this->validate( $cart, $row );
			if ( $reason ) {
				$log_repo->cancel( $row->id, $reason );
				continue;
			}

			$template = $tpl_repo->get( $row->template_id );
			if ( ! $template ) {
				$log_repo->cancel( $row->id, 'template_missing' );
				continue;
			}

			// Generate coupon at send time if needed and not already set.
			if ( 'none' !== $template->coupon_mode && empty( $row->coupon_code ) ) {
				$code = $coupons->resolve( $template, $cart );
				if ( $code ) {
					$log_repo->update( $row->id, array( 'coupon_code' => $code ), array( '%s' ) );
					$row->coupon_code = $code;
				}
			}

			$ok = $mailer->send( $cart, $template, $row );

			if ( $ok ) {
				$log_repo->mark_sent( $row->id );
				cr_carts()->update(
					$cart->id,
					array( 'emails_sent' => (int) $cart->emails_sent + 1 )
				);
				$sent_today++;
				do_action( 'cr_email_sent', (int) $row->id, (int) $cart->id, (int) $template->id );
			} else {
				$log_repo->register_failure( $row, 'wp_mail_failed' );
				do_action( 'cr_email_failed', (int) $row->id, 'wp_mail_failed' );
				Logger::error( 'Email send failed for cart #' . (int) $cart->id );
			}
		}
	}

	/**
	 * Re-validate a row before sending. Returns a cancel reason or ''.
	 *
	 * @param object|null $cart Cart row.
	 * @param object      $row  Log row.
	 * @return string
	 */
	private function validate( $cart, $row ) {
		if ( ! $cart ) {
			return 'cart_deleted';
		}
		if ( 'abandoned' !== $cart->status ) {
			return 'not_abandoned';
		}
		if ( (int) $cart->unsubscribed === 1 ) {
			return 'unsubscribed';
		}
		if ( ! $cart->email || ! is_email( $cart->email ) ) {
			return 'invalid_email';
		}
		// No order placed by this email since abandonment.
		if ( $this->order_since( $cart->email, $cart->abandoned_at ) ) {
			return 'already_purchased';
		}
		return '';
	}

	/**
	 * Whether an order exists for this email after a datetime.
	 *
	 * @param string $email      Email.
	 * @param string $since_utc  UTC datetime.
	 * @return bool
	 */
	private function order_since( $email, $since_utc ) {
		if ( ! $since_utc || ! function_exists( 'wc_get_orders' ) ) {
			return false;
		}
		$orders = wc_get_orders(
			array(
				'billing_email' => $email,
				'date_created'  => '>=' . ( strtotime( $since_utc . ' UTC' ) ),
				'limit'         => 1,
				'return'        => 'ids',
				'status'        => array( 'wc-processing', 'wc-completed', 'wc-on-hold' ),
			)
		);
		return ! empty( $orders );
	}
}
