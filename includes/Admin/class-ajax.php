<?php
/**
 * Admin AJAX handlers. Every handler checks nonce + capability.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

use CartRescue\Emails\Mailer;
use CartRescue\Emails\Renderer;
use CartRescue\Emails\MergeTags;
use CartRescue\Integrations\Webhooks;
use CartRescue\Data\TemplateRepository;
use CartRescue\Data\EmailLogRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Registers admin AJAX endpoints.
 */
class Ajax {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		$actions = array( 'reorder_templates', 'preview_template', 'test_template', 'send_now', 'webhook_test' );
		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_cr_' . $action, array( $this, $action ) );
		}
	}

	/**
	 * Shared guard.
	 *
	 * @return void
	 */
	private function guard() {
		check_ajax_referer( 'cr_admin', 'nonce' );
		if ( ! current_user_can( Menu::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'cart-rescue' ) ), 403 );
		}
	}

	/**
	 * Persist template order.
	 *
	 * @return void
	 */
	public function reorder_templates() {
		$this->guard();
		$ids = isset( $_POST['order'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['order'] ) ) : array();
		( new TemplateRepository() )->reorder( $ids );
		wp_send_json_success();
	}

	/**
	 * Render a template preview with dummy data.
	 *
	 * @return void
	 */
	public function preview_template() {
		$this->guard();
		$template = $this->template_from_post();
		$cart     = $this->dummy_cart();

		$tags = new MergeTags();
		$body = $tags->replace( $template->body, $cart, null );
		$html = ( new Renderer() )->wrap( $body, $cart, null, $template->preheader );

		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * Send a test email.
	 *
	 * @return void
	 */
	public function test_template() {
		$this->guard();
		$template = $this->template_from_post();
		$to       = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';
		if ( ! is_email( $to ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid email.', 'cart-rescue' ) ) );
		}
		$ok = ( new Mailer() )->send_test( $this->dummy_cart(), $template, $to );
		if ( $ok ) {
			wp_send_json_success( array( 'message' => __( 'Test email sent.', 'cart-rescue' ) ) );
		}
		wp_send_json_error( array( 'message' => __( 'Send failed. Check your mail configuration.', 'cart-rescue' ) ) );
	}

	/**
	 * Send a specific template to a real cart immediately.
	 *
	 * @return void
	 */
	public function send_now() {
		$this->guard();
		$cart_id     = isset( $_POST['cart_id'] ) ? absint( wp_unslash( $_POST['cart_id'] ) ) : 0;
		$template_id = isset( $_POST['template_id'] ) ? absint( wp_unslash( $_POST['template_id'] ) ) : 0;

		$cart     = cr_carts()->get( $cart_id );
		$template = ( new TemplateRepository() )->get( $template_id );
		if ( ! $cart || ! $template ) {
			wp_send_json_error( array( 'message' => __( 'Cart or template not found.', 'cart-rescue' ) ) );
		}

		$log_repo = new EmailLogRepository();
		$log_id   = $log_repo->schedule( $cart_id, $template_id, $cart->email, $template->subject, current_time( 'mysql', true ) );
		if ( ! $log_id ) {
			// Already sent/scheduled — create a fresh manual send row anyway.
			$log_id = $log_repo->schedule( $cart_id, $template_id * 1000 + $cart_id, $cart->email, $template->subject, current_time( 'mysql', true ) );
		}
		$log = $log_repo->get( $log_id );

		$ok = ( new Mailer() )->send( $cart, $template, $log );
		if ( $ok ) {
			$log_repo->mark_sent( $log_id );
			cr_carts()->update( $cart_id, array( 'emails_sent' => (int) $cart->emails_sent + 1 ) );
			wp_send_json_success( array( 'message' => __( 'Email sent.', 'cart-rescue' ) ) );
		}
		wp_send_json_error( array( 'message' => __( 'Send failed.', 'cart-rescue' ) ) );
	}

	/**
	 * Send a test webhook payload.
	 *
	 * @return void
	 */
	public function webhook_test() {
		$this->guard();
		$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		if ( ! $url ) {
			wp_send_json_error( array( 'message' => __( 'Enter a URL first.', 'cart-rescue' ) ) );
		}
		( new Webhooks() )->send_test( $url );
		wp_send_json_success( array( 'message' => __( 'Test payload sent. Check the delivery log.', 'cart-rescue' ) ) );
	}

	/**
	 * Build a template object from posted editor fields.
	 *
	 * @return object
	 */
	private function template_from_post() {
		return (object) array(
			'subject'     => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
			'preheader'   => isset( $_POST['preheader'] ) ? sanitize_text_field( wp_unslash( $_POST['preheader'] ) ) : '',
			'body'        => isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '',
			'coupon_mode' => 'none',
			'coupon_code' => '',
		);
	}

	/**
	 * A dummy cart row for previews and tests.
	 *
	 * @return object
	 */
	private function dummy_cart() {
		return (object) array(
			'id'              => 0,
			'recovery_token'  => str_repeat( '0', 32 ),
			'email'           => 'jane@example.com',
			'first_name'      => 'Jane',
			'last_name'       => 'Doe',
			'cart_contents'   => wp_json_encode(
				array(
					array( 'product_id' => 0, 'name' => __( 'Sample Product', 'cart-rescue' ), 'quantity' => 2, 'line_total' => 40, 'image_id' => 0 ),
					array( 'product_id' => 0, 'name' => __( 'Another Product', 'cart-rescue' ), 'quantity' => 1, 'line_total' => 25, 'image_id' => 0 ),
				)
			),
			'cart_item_count' => 3,
			'cart_total'      => 65,
			'currency'        => get_woocommerce_currency(),
			'applied_coupons' => '[]',
			'billing_fields'  => '{}',
			'abandoned_at'    => current_time( 'mysql', true ),
		);
	}
}
