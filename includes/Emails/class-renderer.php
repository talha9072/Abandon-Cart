<?php
/**
 * Wraps a merged email body in the header/footer shell.
 *
 * @package CartRescue
 */

namespace CartRescue\Emails;

use CartRescue\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Produces the final HTML email document.
 */
class Renderer {

	/**
	 * Wrap the body HTML in the shell.
	 *
	 * @param string      $body_html Rendered + merged body.
	 * @param object      $cart      Cart row.
	 * @param object|null $log       Log row (for pixel + unsubscribe).
	 * @param string      $preheader Preheader text.
	 * @return string
	 */
	public function wrap( $body_html, $cart, $log = null, $preheader = '' ) {
		$logo_html = '';
		if ( Settings::get( 'logo_url' ) ) {
			$logo_html = '<img src="' . esc_url( Settings::get( 'logo_url' ) ) . '" alt="' . esc_attr( get_bloginfo( 'name' ) ) . '" style="max-height:56px;" />';
		}

		$unsub_url  = add_query_arg( 'cr_unsub', $cart->recovery_token, home_url( '/' ) );
		$pixel_html = '';
		if ( Settings::is( 'track_opens' ) && $log && ! empty( $log->tracking_token ) ) {
			$pixel_url  = add_query_arg( 'cr_pixel', $log->tracking_token, home_url( '/' ) );
			$pixel_html = '<img src="' . esc_url( $pixel_url ) . '" width="1" height="1" alt="" style="display:block;border:0;" />';
		}

		$brand_color = Settings::get( 'brand_color', '#2563eb' );
		$footer_text = Settings::get( 'footer_text', '' );

		ob_start();
		include CR_PATH . 'includes/Emails/views/shell.php';
		return ob_get_clean();
	}

	/**
	 * Derive a readable plain-text version from HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public function to_plain_text( $html ) {
		$text = preg_replace( '/<(head|style|script)\b[^>]*>.*?<\/\1>/is', '', $html );
		$text = preg_replace( '/<a\b[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/is', '$2 ($1)', $text );
		$text = preg_replace( '/<(br|\/p|\/div|\/tr|\/h[1-6])\s*\/?>/i', "\n", $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		return trim( $text );
	}
}
