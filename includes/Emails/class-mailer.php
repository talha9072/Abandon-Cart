<?php
/**
 * Renders and sends a single reminder email via wp_mail().
 *
 * @package CartRescue
 */

namespace CartRescue\Emails;

use CartRescue\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Composes and dispatches a reminder email.
 */
class Mailer {

	/**
	 * Merge-tag engine.
	 *
	 * @var MergeTags
	 */
	private $tags;

	/**
	 * Renderer.
	 *
	 * @var Renderer
	 */
	private $renderer;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->tags     = new MergeTags();
		$this->renderer = new Renderer();
	}

	/**
	 * Send a reminder email for a queued log row.
	 *
	 * @param object $cart     Cart row.
	 * @param object $template Template row.
	 * @param object $log      Email log row.
	 * @return bool True on success.
	 */
	public function send( $cart, $template, $log ) {
		$subject = $this->tags->replace( $template->subject, $cart, $log );
		$subject = wp_strip_all_tags( $subject );

		/** This filter is documented in the brief §8. */
		$subject = apply_filters( 'cr_email_subject', $subject, $cart, $template );

		$body = $this->tags->replace( $template->body, $cart, $log );

		/** Filter the merged body. */
		$body = apply_filters( 'cr_email_body', $body, $cart, $template );

		$html = $this->renderer->wrap( $body, $cart, $log, $template->preheader );

		$headers = $this->headers();

		do_action( 'cr_before_send_email', $log, $cart, $template );

		// Multipart: register a text/plain alternative.
		$plain = '';
		if ( Settings::is( 'include_plain_text' ) ) {
			$plain = $this->renderer->to_plain_text( $html );
		}

		$alt_body_cb = function ( $phpmailer ) use ( $plain ) {
			if ( $plain ) {
				$phpmailer->AltBody = $plain; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			}
		};
		add_action( 'phpmailer_init', $alt_body_cb );

		$sent = wp_mail( $cart->email, $subject, $html, $headers );

		remove_action( 'phpmailer_init', $alt_body_cb );

		return (bool) $sent;
	}

	/**
	 * Send a raw test email to an address.
	 *
	 * @param object $cart     Dummy cart row.
	 * @param object $template Template row.
	 * @param string $to       Recipient.
	 * @return bool
	 */
	public function send_test( $cart, $template, $to ) {
		$subject = '[' . __( 'TEST', 'cart-rescue' ) . '] ' . wp_strip_all_tags( $this->tags->replace( $template->subject, $cart, null ) );
		$body    = $this->tags->replace( $template->body, $cart, null );
		$html    = $this->renderer->wrap( $body, $cart, null, $template->preheader );
		return (bool) wp_mail( $to, $subject, $html, $this->headers() );
	}

	/**
	 * Build email headers.
	 *
	 * @return array
	 */
	private function headers() {
		$from_name = Settings::get( 'from_name' );
		$from_addr = Settings::get( 'from_address' );
		$reply_to  = Settings::get( 'reply_to' );

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $from_addr && is_email( $from_addr ) ) {
			$headers[] = sprintf( 'From: %s <%s>', $from_name, $from_addr );
		}
		if ( $reply_to && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

		/** Filter email headers. */
		return apply_filters( 'cr_email_headers', $headers );
	}
}
