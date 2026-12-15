<?php
/**
 * Uninstall handler: remove plugin tables, options and cron schedules.
 *
 * @package Farovation_WpDoctor
 * @noinspection PhpUndefinedVariableInspection
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Drop plugin tables.
$prefix = $wpdb->prefix . 'fwd_';
foreach ( array( 'events', 'metrics', 'changes', 'jobs' ) as $table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$prefix}{$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

// Options to remove.
$options = array(
	'fwd_settings',
	'fwd_settings_version',
	'fwd_db_version',
	'fwd_site_id',
	'fwd_last_scan',
	'fwd_last_email',
	'fwd_email_state',
	'fwd_protected_paths',
	'fwd_opcache_snapshot',
	'fwd_disable_xmlrpc',
	'fwd_real_cron_marker',
	'fwd_server_agent_path',
	'fwd_server_agent_url',
	'fwd_last_test_mail',
	'fwd_lock_scan',
	'fwd_lock_cleanup',
	'fwd_lock_report',
);
foreach ( $options as $option ) {
	delete_option( $option );
}

// Cron.
wp_clear_scheduled_hook( 'fwd_hourly_scan' );
wp_clear_scheduled_hook( 'fwd_daily_cleanup' );
wp_clear_scheduled_hook( 'fwd_daily_report' );

// Note: backup files in wp-content/uploads/fwd are left; the admin can delete
// the uploads/fwd directory manually after verifying no rollback is needed.