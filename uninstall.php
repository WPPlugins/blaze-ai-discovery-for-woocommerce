<?php
/**
 * Clean uninstall — drop tables, remove options.
 *
 * @package BlazeAiDiscovery
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Drop custom tables.
$blazeaid_tables = [
	$wpdb->prefix . 'blazeaid_visits',
	$wpdb->prefix . 'blazeaid_orders',
	$wpdb->prefix . 'blazeaid_scores',
	$wpdb->prefix . 'blazeaid_endpoint_log',
	$wpdb->prefix . 'blazeaid_audits',
];

foreach ( $blazeaid_tables as $blazeaid_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $blazeaid_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
}

// Remove options.
$blazeaid_options = [
	'blazeaid_db_version',
	'blazeaid_payload_salt',
	'blazeaid_visitor_salt',
	'blazeaid_license_key',
	'blazeaid_license_status',
	'blazeaid_needs_activation_audit',
	'blazeaid_llms_txt_content',
	'blazeaid_return_policy',
	'blazeaid_cloud_consent',
	'blazeaid_feed_generated_at',
	'blazeaid_feed_product_count',
	'blazeaid_llms_txt_description',
];

foreach ( $blazeaid_options as $blazeaid_option ) {
	delete_option( $blazeaid_option );
}

// Unschedule Action Scheduler jobs.
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'blazeaid_retention_cleanup' );
	as_unschedule_all_actions( 'blazeaid_batch_score' );
	as_unschedule_all_actions( 'blazeaid_feed_refresh' );
}
