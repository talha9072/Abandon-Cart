<?php
/**
 * Admin misconfiguration notices.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

use CartRescue\Data\TemplateRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Warns about common misconfigurations.
 */
class Notices {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Render notices on plugin screens.
	 *
	 * @return void
	 */
	public function render() {
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( (string) $screen->id, 'cart-rescue' ) ) {
			return;
		}

		// No active templates.
		$active = ( new TemplateRepository() )->all( true );
		if ( empty( $active ) ) {
			$this->warn(
				sprintf(
					/* translators: %s: templates page URL. */
					__( 'Cart Rescue has no active email templates, so no reminders will be sent. <a href="%s">Add one</a>.', 'cart-rescue' ),
					esc_url( admin_url( 'admin.php?page=cart-rescue-templates' ) )
				)
			);
		}

		// Action Scheduler availability.
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			$this->warn( __( 'Action Scheduler is not available. Cart Rescue needs it (bundled with WooCommerce) to send emails.', 'cart-rescue' ) );
		} elseif ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( 'cr_process_queue', array(), 'cart-rescue' ) ) {
			$this->warn( __( 'The Cart Rescue email queue is not scheduled. Try deactivating and reactivating the plugin.', 'cart-rescue' ) );
		}
	}

	/**
	 * Output a warning notice (message may contain a safe link).
	 *
	 * @param string $message HTML message.
	 * @return void
	 */
	private function warn( $message ) {
		echo '<div class="notice notice-warning"><p>' . wp_kses_post( $message ) . '</p></div>';
	}
}
