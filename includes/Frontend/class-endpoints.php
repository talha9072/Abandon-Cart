<?php
/**
 * Tracking endpoints: open pixel and unsubscribe.
 *
 * @package CartRescue
 */

namespace CartRescue\Frontend;

use CartRescue\Settings;
use CartRescue\Data\EmailLogRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Handles ?cr_pixel= and ?cr_unsub= on init.
 */
class Endpoints {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'maybe_handle' ), 1 );
	}

	/**
	 * Dispatch pixel / unsubscribe requests.
	 *
	 * @return void
	 */
	public function maybe_handle() {
		if ( isset( $_GET['cr_pixel'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->pixel( sanitize_text_field( wp_unslash( $_GET['cr_pixel'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( isset( $_GET['cr_unsub'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->unsubscribe( sanitize_text_field( wp_unslash( $_GET['cr_unsub'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
	}

	/**
	 * Open-tracking pixel. Always returns a 1x1 GIF.
	 *
	 * @param string $token Tracking token.
	 * @return void
	 */
	private function pixel( $token ) {
		if ( Settings::is( 'track_opens' ) && preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			$repo = new EmailLogRepository();
			$log  = $repo->get_by_token( $token );
			if ( $log ) {
				$data = array( 'open_count' => (int) $log->open_count + 1 );
				$fmt  = array( '%d' );
				if ( empty( $log->opened_at ) ) {
					$data['opened_at'] = current_time( 'mysql', true );
					$fmt[]             = '%s';
					do_action( 'cr_email_opened', (int) $log->id );
				}
				$repo->update( $log->id, $data, $fmt );
			}
		}

		// Always emit the GIF regardless of validity (no oracle).
		nocache_headers();
		header( 'Content-Type: image/gif' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		// 1x1 transparent GIF.
		echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/**
	 * Unsubscribe every row for the email tied to a recovery token.
	 *
	 * @param string $token Recovery token.
	 * @return void
	 */
	private function unsubscribe( $token ) {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			$this->render_unsub_page( false, '' );
		}

		$cart = cr_carts()->get_by_token( $token );
		if ( ! $cart || ! $cart->email ) {
			$this->render_unsub_page( false, '' );
		}

		$email = $cart->email;

		// Undo path.
		if ( isset( $_GET['cr_undo'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$undo_ok = get_transient( 'cr_unsub_' . md5( $email ) );
			if ( $undo_ok ) {
				cr_carts()->resubscribe_email( $email );
				delete_transient( 'cr_unsub_' . md5( $email ) );
				$this->render_unsub_page( true, $email, true );
			}
			$this->render_unsub_page( false, $email );
		}

		cr_carts()->unsubscribe_email( $email );
		( new EmailLogRepository() )->cancel_scheduled_for_email( $email, 'unsubscribed' );
		set_transient( 'cr_unsub_' . md5( $email ), 1, 10 * MINUTE_IN_SECONDS );

		do_action( 'cr_unsubscribed', $email );

		$undo_url = add_query_arg(
			array(
				'cr_unsub' => $token,
				'cr_undo'  => 1,
			),
			home_url( '/' )
		);
		$this->render_unsub_page( true, $email, false, $undo_url );
	}

	/**
	 * Render the (theme-overridable) unsubscribe confirmation page.
	 *
	 * @param bool   $success Whether unsubscribe succeeded.
	 * @param string $email   Email.
	 * @param bool   $undone  Whether this was an undo confirmation.
	 * @param string $undo_url Undo URL.
	 * @return void
	 */
	private function render_unsub_page( $success, $email, $undone = false, $undo_url = '' ) {
		$template = locate_template( 'cart-rescue/unsubscribed.php' );
		if ( ! $template ) {
			$template = CR_PATH . 'includes/Frontend/views/unsubscribed.php';
		}

		nocache_headers();
		status_header( 200 );
		if ( is_readable( $template ) ) {
			include $template;
		}
		exit;
	}
}
