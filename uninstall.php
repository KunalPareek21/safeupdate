<?php
/**
 * Uninstall handler â€” removes all plugin data when uninstalled.
 *
 * This file is called by WordPress when the user uninstalls the plugin
 * from the Plugins page. It must be a standalone file.
 *
 * @package SafeUpdateAI
 */

// Prevent direct access.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Drop all plugin tables.
global $wpdb;

$tables = [
	'safeupdate_restore_points',
	'safeupdate_update_events',
	'safeupdate_conflicts',
	'safeupdate_health_snapshots',
	'safeupdate_logs',
	'SAFEUPDATE_usage',
];

foreach ( $tables as $table ) {
	$full_table = $wpdb->prefix . $table;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$full_table}" );
}

// Delete all plugin options.
$options = [
	'safeupdate_settings',
	'safeupdate_secure_settings',
	'safeupdate_activated_at',
	'safeupdate_version',
	'safeupdate_db_version',
	// Recovery / Safe Mode options.
	'safeupdate_recovery_mode',
	'safeupdate_recovery_entered_at',
	'safeupdate_recovery_reason',
	'safeupdate_isolated_plugin',
	'safeupdate_pre_isolation_plugins',
	'safeupdate_last_update',
	'safeupdate_bootstrap_initialized',
];

foreach ( $options as $option ) {
	delete_option( $option );
	delete_site_option( $option );
}

// Clear transients.
delete_transient( 'safeupdate_daily_count' );

// Clear all cached AI response transients.
$wpdb->query(
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_safeupdate_%' OR option_name LIKE '_transient_timeout_safeupdate_%'"
);
