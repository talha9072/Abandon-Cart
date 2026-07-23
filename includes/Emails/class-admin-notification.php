<?php
/**
 * Admin notifications on cart abandonment and recovery, with digest mode.
 *
 * @package CartRescue
 */

namespace CartRescue\Emails;

use CartRescue\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Notifies the store owner instantly or in batched digests.
 */
class AdminNotification {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'cr_cart_abandoned', array( $this, 'on_abandoned' ), 30, 2 );
		add_action( 'cr_cart_recovered', array( $this, 'on_recovered' ), 30, 2 );
		add_action( 'cr_admin_digest', array( $this, 'send_digest' ) );

		$this->maybe_schedule_digest();
	}

	/**
	 * Handle abandonment notification.
	 *
	 * @param int    $cart_id Cart ID.
	 * @param object $cart    Cart row.
	 * @return void
	 */
	public function on_abandoned( $cart_id, $cart ) {
		if ( ! Settings::is( 'admin_notify_abandon' ) || 'ignored' === $cart->status ) {
			return;
		}
		$mode = Settings::get( 'admin_notify_digest', 'daily' );
		if ( 'instant' === $mode ) {
			$this->send_single( $cart, 'abandoned' );
		} else {
			$this->queue_for_digest( $cart_id, 'abandoned' );
		}
	}

	/**
	 * Handle recovery notification.
	 *
	 * @param int $cart_id  Cart ID.
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function on_recovered( $cart_id, $order_id ) {
		if ( ! Settings::is( 'admin_notify_recover' ) ) {
			return;
		}
		$cart = cr_carts()->get( $cart_id );
		if ( ! $cart ) {
			return;
		}
		$mode = Settings::get( 'admin_notify_digest', 'daily' );
		if ( 'instant' === $mode ) {
			$this->send_single( $cart, 'recovered' );
		} else {
			$this->queue_for_digest( $cart_id, 'recovered' );
		}
	}

	/**
	 * Send a single (instant) notification.
	 *
	 * @param object $cart Cart row.
	 * @param string $type abandoned|recovered.
	 * @return void
	 */
	private function send_single( $cart, $type ) {
		$subject = 'recovered' === $type
			? sprintf( __( '[%s] Cart recovered!', 'cart-rescue' ), get_bloginfo( 'name' ) )
			: sprintf( __( '[%s] Cart abandoned', 'cart-rescue' ), get_bloginfo( 'name' ) );

		$detail_url = admin_url( 'admin.php?page=cart-rescue-carts&cart_id=' . (int) $cart->id );

		$lines   = array();
		$lines[] = '<p><strong>' . esc_html( trim( $cart->first_name . ' ' . $cart->last_name ) ) . '</strong> (' . esc_html( $cart->email ) . ')</p>';
		$lines[] = '<p>' . esc_html__( 'Total:', 'cart-rescue' ) . ' ' . wp_kses_post( cr_price( $cart->cart_total, $cart->currency ) ) . '</p>';
		$lines[] = '<p>' . esc_html__( 'Items:', 'cart-rescue' ) . ' ' . (int) $cart->cart_item_count . '</p>';
		$lines[] = '<p><a href="' . esc_url( $detail_url ) . '">' . esc_html__( 'View cart in admin', 'cart-rescue' ) . '</a></p>';

		$this->mail( $subject, implode( "\n", $lines ) );
	}

	/**
	 * Queue a cart for the next digest.
	 *
	 * @param int    $cart_id Cart ID.
	 * @param string $type    abandoned|recovered.
	 * @return void
	 */
	private function queue_for_digest( $cart_id, $type ) {
		$queue = get_option( 'cr_digest_queue', array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}
		$queue[] = array(
			'cart_id' => (int) $cart_id,
			'type'    => $type,
		);
		update_option( 'cr_digest_queue', $queue, false );
	}

	/**
	 * Send the accumulated digest.
	 *
	 * @return void
	 */
	public function send_digest() {
		$queue = get_option( 'cr_digest_queue', array() );
		if ( empty( $queue ) || ! is_array( $queue ) ) {
			return;
		}
		update_option( 'cr_digest_queue', array(), false );

		$abandoned = array();
		$recovered = array();
		foreach ( $queue as $entry ) {
			$cart = cr_carts()->get( $entry['cart_id'] );
			if ( ! $cart ) {
				continue;
			}
			if ( 'recovered' === $entry['type'] ) {
				$recovered[] = $cart;
			} else {
				$abandoned[] = $cart;
			}
		}

		if ( empty( $abandoned ) && empty( $recovered ) ) {
			return;
		}

		$html  = '<h2>' . esc_html__( 'Cart Rescue digest', 'cart-rescue' ) . '</h2>';
		$html .= $this->digest_section( __( 'Recovered carts', 'cart-rescue' ), $recovered );
		$html .= $this->digest_section( __( 'Abandoned carts', 'cart-rescue' ), $abandoned );

		$this->mail(
			sprintf( __( '[%s] Cart Rescue digest', 'cart-rescue' ), get_bloginfo( 'name' ) ),
			$html
		);
	}

	/**
	 * Build one digest section.
	 *
	 * @param string   $title Section title.
	 * @param object[] $carts Carts.
	 * @return string
	 */
	private function digest_section( $title, $carts ) {
		if ( empty( $carts ) ) {
			return '';
		}
		$out = '<h3>' . esc_html( $title ) . ' (' . count( $carts ) . ')</h3><ul>';
		foreach ( $carts as $cart ) {
			$out .= '<li>' . esc_html( $cart->email ) . ' — ' . wp_kses_post( cr_price( $cart->cart_total, $cart->currency ) ) . '</li>';
		}
		$out .= '</ul>';
		return $out;
	}

	/**
	 * Ensure the digest recurring action matches the setting.
	 *
	 * @return void
	 */
	private function maybe_schedule_digest() {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		$mode = Settings::get( 'admin_notify_digest', 'daily' );
		$want = ( Settings::is( 'admin_notify_abandon' ) || Settings::is( 'admin_notify_recover' ) ) && in_array( $mode, array( 'hourly', 'daily' ), true );

		$scheduled = as_has_scheduled_action( 'cr_admin_digest', array(), 'cart-rescue' );

		if ( $want && ! $scheduled ) {
			$interval = 'hourly' === $mode ? HOUR_IN_SECONDS : DAY_IN_SECONDS;
			as_schedule_recurring_action( time() + $interval, $interval, 'cr_admin_digest', array(), 'cart-rescue' );
		} elseif ( ! $want && $scheduled ) {
			as_unschedule_all_actions( 'cr_admin_digest', array(), 'cart-rescue' );
		}
	}

	/**
	 * Send an HTML email to the configured recipients.
	 *
	 * @param string $subject Subject.
	 * @param string $body    HTML body.
	 * @return void
	 */
	private function mail( $subject, $body ) {
		$recipients = Settings::get( 'admin_notify_recipients', get_option( 'admin_email' ) );
		$list       = array_filter( array_map( 'trim', explode( ',', (string) $recipients ) ), 'is_email' );
		if ( empty( $list ) ) {
			$list = array( get_option( 'admin_email' ) );
		}
		wp_mail( $list, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
