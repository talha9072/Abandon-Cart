<?php
/**
 * Activation handler.
 *
 * @package CartRescue
 */

namespace CartRescue;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on plugin activation.
 */
class Activator {

	/**
	 * Activate: install schema, seed data, schedule jobs.
	 *
	 * @return void
	 */
	public static function activate() {
		Install::run();

		// Recurring jobs are (re)scheduled by the Cron\Jobs class on init,
		// but ensure the first run is queued immediately after activation.
		if ( class_exists( 'ActionScheduler' ) || function_exists( 'as_schedule_recurring_action' ) ) {
			Cron\Jobs::schedule_recurring();
		}

		set_transient( 'cr_activated', 1, 60 );
		flush_rewrite_rules();
	}
}
