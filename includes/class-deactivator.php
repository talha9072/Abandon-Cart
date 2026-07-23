<?php
/**
 * Deactivation handler. Leaves data intact.
 *
 * @package CartRescue
 */

namespace CartRescue;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on plugin deactivation.
 */
class Deactivator {

	/**
	 * Deactivate: unschedule recurring jobs. Data is preserved.
	 *
	 * @return void
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			$hooks = array(
				'cr_detect_abandoned',
				'cr_process_queue',
				'cr_mark_lost',
				'cr_cleanup_coupons',
				'cr_cleanup_data',
				'cr_admin_digest',
			);
			foreach ( $hooks as $hook ) {
				as_unschedule_all_actions( $hook, array(), 'cart-rescue' );
			}
		}
		flush_rewrite_rules();
	}
}
