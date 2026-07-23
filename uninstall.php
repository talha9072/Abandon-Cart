<?php
/**
 * Uninstall handler. Removes all data only when the user opted in.
 *
 * @package CartRescue
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$settings = get_option( 'cr_settings', array() );
$delete   = is_array( $settings ) && isset( $settings['delete_on_uninstall'] ) && 'yes' === $settings['delete_on_uninstall'];

if ( ! $delete ) {
	return;
}

// Drop custom tables.
$tables = array( 'carts', 'templates', 'email_log', 'product_stats' );
foreach ( $tables as $t ) {
	$name = $wpdb->prefix . 'cr_' . $t;
	$wpdb->query( "DROP TABLE IF EXISTS {$name}" ); // phpcs:ignore WordPress.DB
}

// Delete options.
$options = array(
	'cr_settings', 'cr_db_version', 'cr_install_time', 'cr_webhook_secret',
	'cr_webhook_log', 'cr_digest_queue', 'cr_import_done', 'cr_import_marker',
);
foreach ( $options as $option ) {
	delete_option( $option );
}

// Delete transients created by the plugin.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_cr_%' OR option_name LIKE '_transient_timeout_cr_%'" ); // phpcs:ignore WordPress.DB

// Unschedule Action Scheduler jobs.
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	foreach ( array( 'cr_detect_abandoned', 'cr_process_queue', 'cr_mark_lost', 'cr_cleanup_coupons', 'cr_cleanup_data', 'cr_admin_digest', 'cr_deliver_webhook', 'cr_import_batch' ) as $hook ) {
		as_unschedule_all_actions( $hook, array(), 'cart-rescue' );
	}
}
