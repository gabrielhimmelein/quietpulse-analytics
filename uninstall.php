<?php
/**
 * Uninstall QuietPulse Analytics.
 * Only deletes tables, options, scheduled hooks, and GeoIP uploads if the user
 * explicitly enabled "delete_data_on_uninstall" in Settings.
 *
 * @package QuietPulseAnalytics
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$quietpulse_settings = get_option( 'quietpulse_settings', array() );
$quietpulse_delete   = is_array( $quietpulse_settings ) && ! empty( $quietpulse_settings['delete_data_on_uninstall'] );

wp_clear_scheduled_hook( 'quietpulse_daily_maintenance' );
wp_clear_scheduled_hook( 'quietpulse_weekly_digest' );
delete_transient( 'quietpulse_admin_bar_stats' );

if ( ! $quietpulse_delete ) {
	return;
}

global $wpdb;

$quietpulse_tables = array(
	$wpdb->prefix . 'quietpulse_views',
	$wpdb->prefix . 'quietpulse_events',
	$wpdb->prefix . 'quietpulse_visitors',
	$wpdb->prefix . 'quietpulse_categories',
	$wpdb->prefix . 'quietpulse_daily_stats',
);

foreach ( $quietpulse_tables as $quietpulse_table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$wpdb->query( "DROP TABLE IF EXISTS `{$quietpulse_table}`" );
}

delete_option( 'quietpulse_settings' );
delete_option( 'quietpulse_db_version' );
delete_option( 'quietpulse_daily_salt' );
delete_option( 'quietpulse_import_log' );

$quietpulse_upload_dir = wp_upload_dir();
$quietpulse_dir        = trailingslashit( $quietpulse_upload_dir['basedir'] ) . 'quietpulse-analytics';
if ( is_dir( $quietpulse_dir ) ) {
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	WP_Filesystem();
	global $wp_filesystem;
	if ( is_object( $wp_filesystem ) ) {
		$wp_filesystem->rmdir( $quietpulse_dir, true );
	}
}
