<?php
/**
 * Outbound webhooks for cart.abandoned and cart.recovered.
 *
 * @package CartRescue
 */

namespace CartRescue\Integrations;

use CartRescue\Settings;
use CartRescue\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Dispatches signed webhook payloads via Action Scheduler.
 */
class Webhooks {

	/**
	 * Delivery log option key.
	 *
	 * @var string
	 */
	private const LOG_OPTION = 'cr_webhook_log';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'cr_cart_abandoned', array( $this, 'on_abandoned' ), 20, 2 );
		add_action( 'cr_cart_recovered', array( $this, 'on_recovered' ), 20, 2 );
		add_action( 'cr_deliver_webhook', array( $this, 'deliver' ), 10, 3 );
	}

	/**
	 * Queue an abandoned webhook.
	 *
	 * @param int    $cart_id Cart ID.
	 * @param object $cart    Cart row.
	 * @return void
	 */
	public function on_abandoned( $cart_id, $cart ) {
		if ( ! Settings::is( 'webhook_abandoned_on' ) || 'ignored' === $cart->status ) {
			return;
		}
		$url = esc_url_raw( Settings::get( 'webhook_abandoned_url' ) );
		if ( ! $url ) {
			return;
		}
		$payload = $this->build_payload( 'cart.abandoned', $cart, null );
		$this->queue( $url, $payload );
	}

	/**
	 * Queue a recovered webhook.
	 *
	 * @param int $cart_id  Cart ID.
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function on_recovered( $cart_id, $order_id ) {
		if ( ! Settings::is( 'webhook_recovered_on' ) ) {
			return;
		}
		$url = esc_url_raw( Settings::get( 'webhook_recovered_url' ) );
		if ( ! $url ) {
			return;
		}
		$cart    = cr_carts()->get( $cart_id );
		$payload = $this->build_payload( 'cart.recovered', $cart, $order_id );
		$this->queue( $url, $payload );
	}

	/**
	 * Build the JSON payload array.
	 *
	 * @param string      $event    Event name.
	 * @param object      $cart     Cart row.
	 * @param int|null    $order_id Order ID for recovered.
	 * @return array
	 */
	public function build_payload( $event, $cart, $order_id ) {
		$items = json_decode( (string) $cart->cart_contents, true );
		$data  = array(
			'event'     => $event,
			'timestamp' => gmdate( 'c' ),
			'site_url'  => home_url( '/' ),
			'cart'      => array(
				'id'           => (int) $cart->id,
				'email'        => $cart->email,
				'first_name'   => $cart->first_name,
				'last_name'    => $cart->last_name,
				'phone'        => $cart->phone,
				'user_id'      => (int) $cart->user_id,
				'total'        => $cart->cart_total,
				'currency'     => $cart->currency,
				'item_count'   => (int) $cart->cart_item_count,
				'abandoned_at' => $cart->abandoned_at,
				'recovery_url' => add_query_arg( 'cr_recover', $cart->recovery_token, wc_get_checkout_url() ),
				'items'        => is_array( $items ) ? $items : array(),
			),
			'order'     => null,
		);

		if ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$data['order'] = array(
					'id'     => $order->get_id(),
					'total'  => $order->get_total(),
					'status' => $order->get_status(),
				);
			}
		}
		return $data;
	}

	/**
	 * Queue a delivery through Action Scheduler.
	 *
	 * @param string $url     Endpoint.
	 * @param array  $payload Payload.
	 * @return void
	 */
	private function queue( $url, array $payload ) {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( 'cr_deliver_webhook', array( $url, wp_json_encode( $payload ), 0 ), 'cart-rescue' );
		} else {
			$this->deliver( $url, wp_json_encode( $payload ), 0 );
		}
	}

	/**
	 * Deliver a payload, retrying via re-queue with backoff.
	 *
	 * @param string $url     Endpoint.
	 * @param string $body    JSON body.
	 * @param int    $attempt Attempt count.
	 * @return void
	 */
	public function deliver( $url, $body, $attempt = 0 ) {
		$secret    = (string) get_option( 'cr_webhook_secret', '' );
		$signature = hash_hmac( 'sha256', $body, $secret );

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type'    => 'application/json',
					'X-CR-Signature'  => 'sha256=' . $signature,
					'User-Agent'      => 'CartRescue/' . CR_VERSION,
				),
				'body'    => $body,
			)
		);

		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$snippet = is_wp_error( $response ) ? $response->get_error_message() : substr( (string) wp_remote_retrieve_body( $response ), 0, 200 );

		$this->log_delivery( $url, $code, $snippet, (int) $attempt );

		$ok = $code >= 200 && $code < 300;
		if ( ! $ok && $attempt < 3 ) {
			$next  = $attempt + 1;
			$delay = pow( 5, $next ) * MINUTE_IN_SECONDS; // 5, 25, 125 min.
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time() + $delay, 'cr_deliver_webhook', array( $url, $body, $next ), 'cart-rescue' );
			}
		}
	}

	/**
	 * Store a rolling delivery log (last 50).
	 *
	 * @param string $url     Endpoint.
	 * @param int    $code    HTTP status.
	 * @param string $snippet Response snippet.
	 * @param int    $attempt Attempt.
	 * @return void
	 */
	private function log_delivery( $url, $code, $snippet, $attempt ) {
		$log   = get_option( self::LOG_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift(
			$log,
			array(
				'time'    => current_time( 'mysql' ),
				'url'     => $url,
				'code'    => $code,
				'attempt' => $attempt,
				'snippet' => $snippet,
			)
		);
		$log = array_slice( $log, 0, 50 );
		update_option( self::LOG_OPTION, $log, false );
	}

	/**
	 * Send a test payload to an endpoint.
	 *
	 * @param string $url Endpoint.
	 * @return void
	 */
	public function send_test( $url ) {
		$payload = array(
			'event'     => 'cart.test',
			'timestamp' => gmdate( 'c' ),
			'site_url'  => home_url( '/' ),
			'cart'      => array( 'id' => 0, 'email' => 'test@example.com' ),
			'order'     => null,
		);
		$this->deliver( $url, wp_json_encode( $payload ), 0 );
	}
}
