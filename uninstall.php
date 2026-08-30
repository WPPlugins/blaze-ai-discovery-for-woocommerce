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
	'blazeaid_site_token',
	'blazeaid_visibility_last_run',
	'blazeaid_onboarding',
	'blazeaid_installed_at',
	'blazeaid_scoring_bootstrapped',
	'blazeaid_needs_first_scoring',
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

delete_transient( 'blazeaid_scoring_progress' );
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'blazeaid_run_audit' );
	as_unschedule_all_actions( 'blazeaid_batch_score_healthcheck' );
	as_unschedule_all_actions( 'blazeaid_visibility_refresh' );
	as_unschedule_all_actions( 'blazeaid_visibility_monthly' );
}
$blazeaid_upload   = wp_upload_dir();
$blazeaid_feed_dir = trailingslashit( $blazeaid_upload['basedir'] ) . 'blazeaid';
if ( is_dir( $blazeaid_feed_dir ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( WP_Filesystem() ) {
		global $wp_filesystem;
		if ( $wp_filesystem instanceof WP_Filesystem_Base ) {
			$wp_filesystem->delete( $blazeaid_feed_dir, true );
		}
	}
}
// Transient-backed throttles, daily caps and the probe cache: delete them
// now rather than waiting for expiry (the timeout rows would otherwise
// linger until the next cron sweep). esc_like() turns every underscore in
// the prefix into an explicit `\_` so LIKE does not treat it as a wildcard.
$blazeaid_transient_like = $wpdb->esc_like( '_transient_blazeaid_' ) . '%';
$blazeaid_timeout_like   = $wpdb->esc_like( '_transient_timeout_blazeaid_' ) . '%';
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$blazeaid_transient_like,
		$blazeaid_timeout_like
	)
);
wp_cache_flush();
