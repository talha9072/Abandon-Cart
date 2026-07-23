<?php
/**
 * Decides which emails to queue when a cart is abandoned.
 *
 * @package CartRescue
 */

namespace CartRescue\Emails;

use CartRescue\Data\TemplateRepository;
use CartRescue\Data\EmailLogRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the send sequence for an abandoned cart.
 */
class Scheduler {

	/**
	 * Schedule the full active-template sequence for a cart.
	 *
	 * @param object $cart Cart row.
	 * @return int Number of rows scheduled.
	 */
	public function schedule_sequence( $cart ) {
		$templates = ( new TemplateRepository() )->all( true );
		if ( empty( $templates ) ) {
			return 0;
		}

		$log_repo  = new EmailLogRepository();
		$abandoned = $cart->abandoned_at ? strtotime( $cart->abandoned_at . ' UTC' ) : time();
		$scheduled = 0;

		foreach ( $templates as $template ) {
			// Cart total range check.
			$total = (float) $cart->cart_total;
			if ( (float) $template->min_cart_total > 0 && $total < (float) $template->min_cart_total ) {
				continue;
			}
			if ( (float) $template->max_cart_total > 0 && $total > (float) $template->max_cart_total ) {
				continue;
			}

			$send_at = gmdate( 'Y-m-d H:i:s', $abandoned + $this->delay_seconds( $template ) );

			$id = $log_repo->schedule(
				(int) $cart->id,
				(int) $template->id,
				$cart->email,
				$template->subject,
				$send_at
			);
			if ( $id ) {
				$scheduled++;
			}
		}

		return $scheduled;
	}

	/**
	 * Convert a template delay into seconds.
	 *
	 * @param object $template Template row.
	 * @return int
	 */
	private function delay_seconds( $template ) {
		$value = max( 0, (int) $template->delay_value );
		switch ( $template->delay_unit ) {
			case 'minutes':
				return $value * MINUTE_IN_SECONDS;
			case 'days':
				return $value * DAY_IN_SECONDS;
			case 'hours':
			default:
				return $value * HOUR_IN_SECONDS;
		}
	}
}
