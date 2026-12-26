<?php
/**
 * Uninstall handler for PWL Web Vitals Tracker.
 *
 * Removes plugin settings, cached transients, and stored post meta
 * when the plugin is deleted from the WordPress admin.
 *
 * @package PWL_Web_Vitals_Tracker
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'pwl_wvt_settings' );
delete_option( 'pwl_wvt_url_reports' );
delete_option( 'pwl_wvt_meta_indexed' );
delete_option( 'pwl_wvt_db_version' );
delete_option( 'pwl_wvt_history_last_pruned' );
delete_site_transient( 'pwl_wvt_github_release' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}pwl_wvt_history" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}pwl_wvt_results" );

// Remove stored CWV results from post and term meta.
delete_post_meta_by_key( '_pwl_wvt_last_results' );
delete_post_meta_by_key( '_pwl_wvt_last_full_reports' );
delete_post_meta_by_key( '_pwl_wvt_mobile_score' );
delete_post_meta_by_key( '_pwl_wvt_mobile_status' );
delete_post_meta_by_key( '_pwl_wvt_desktop_score' );
delete_post_meta_by_key( '_pwl_wvt_desktop_status' );
delete_metadata( 'term', 0, '_pwl_wvt_last_results', '', true );
delete_metadata( 'term', 0, '_pwl_wvt_last_full_reports', '', true );
delete_metadata( 'term', 0, '_pwl_wvt_mobile_score', '', true );
delete_metadata( 'term', 0, '_pwl_wvt_mobile_status', '', true );
delete_metadata( 'term', 0, '_pwl_wvt_desktop_score', '', true );
delete_metadata( 'term', 0, '_pwl_wvt_desktop_status', '', true );
