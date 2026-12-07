<?php
/**
 * Toran Plugin Uninstall
 * 
 * Cleans up all plugin data when uninstalled.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete all options
delete_option( 'toran_widget_settings' );
delete_option( 'toran_widget_id' );
delete_option( 'toran_widget_type' );
delete_option( 'toran_widget_activated_at' );
delete_option( 'toran_excluded_pages' );
delete_option( 'toran_plan_data' );
delete_option( 'toran_auth_key' );
delete_option( 'toran_db_version' );
delete_option( 'toran_ip_salt' );
delete_option( 'toran_review_ask_state' );
delete_option( 'toran_widget_served_days' );
delete_option( 'toran_widget_served_last_day' );

// Delete transients
delete_transient( 'toran_analytics_cache' );
delete_transient( 'toran_plan_cache' );
delete_transient( 'toran_publish_error' );
delete_transient( 'toran_publish_success' );

// Drop analytics table
global $wpdb;
$toran_table_name = $wpdb->prefix . 'toran_analytics';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall cleanup of plugin-owned table, no caching applicable.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $toran_table_name ) );
