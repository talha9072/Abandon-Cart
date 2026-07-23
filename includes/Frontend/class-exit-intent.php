<?php
/**
 * Exit-intent popup renderer.
 *
 * @package CartRescue
 */

namespace CartRescue\Frontend;

use CartRescue\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the exit-intent modal markup in the footer when enabled.
 */
class ExitIntent {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! Settings::is( 'exit_intent_on' ) ) {
			return;
		}
		add_action( 'wp_footer', array( $this, 'render' ) );
	}

	/**
	 * Render the modal (hidden until JS triggers it).
	 *
	 * @return void
	 */
	public function render() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() || is_checkout() ) {
			return;
		}
		if ( is_order_received_page() ) {
			return;
		}

		$template = locate_template( 'cart-rescue/exit-intent.php' );
		if ( $template ) {
			include $template;
			return;
		}

		$heading = Settings::get( 'exit_intent_heading' );
		$body    = Settings::get( 'exit_intent_body' );
		?>
		<div class="cr-exit-overlay" id="cr-exit-intent" role="dialog" aria-modal="true" aria-labelledby="cr-exit-heading" hidden>
			<div class="cr-exit-modal">
				<button type="button" class="cr-exit-close" aria-label="<?php esc_attr_e( 'Close', 'cart-rescue' ); ?>">&times;</button>
				<h2 id="cr-exit-heading"><?php echo esc_html( $heading ); ?></h2>
				<p><?php echo esc_html( $body ); ?></p>
				<form class="cr-exit-form">
					<label for="cr-exit-email" class="screen-reader-text"><?php esc_html_e( 'Email address', 'cart-rescue' ); ?></label>
					<input type="email" id="cr-exit-email" name="email" required placeholder="<?php esc_attr_e( 'you@example.com', 'cart-rescue' ); ?>" />
					<input type="text" name="cr_hp" class="cr-hp" tabindex="-1" autocomplete="off" aria-hidden="true" />
					<button type="submit"><?php esc_html_e( 'Save my cart', 'cart-rescue' ); ?></button>
				</form>
				<p class="cr-exit-message" role="status" aria-live="polite"></p>
			</div>
		</div>
		<?php
	}
}
