<?php
/**
 * Clean uninstall — drop tables, remove options. On multisite every site is
 * cleaned (plugins can only be deleted from the network admin, so an
 * uninstall there is always network-wide).
 *
 * @package BlazeAiDiscovery
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove everything this plugin stored for the current site.
 */
function blazeaid_uninstall_site(): void {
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
		'blazeaid_version',
		'blazeaid_pending_install',
		'blazeaid_flush_rewrite',
		'blazeaid_scoring_lock',
		'blazeaid_feed_progress',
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

	// Unschedule Action Scheduler jobs: every hook by name, then the group.
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		try {
			as_unschedule_all_actions( 'blazeaid_retention_cleanup' );
			as_unschedule_all_actions( 'blazeaid_batch_score' );
			as_unschedule_all_actions( 'blazeaid_batch_score_healthcheck' );
			as_unschedule_all_actions( 'blazeaid_feed_refresh' );
			as_unschedule_all_actions( 'blazeaid_run_audit' );
			as_unschedule_all_actions( 'blazeaid_visibility_refresh' );
			as_unschedule_all_actions( 'blazeaid_visibility_monthly' );
			as_unschedule_all_actions( '', [], 'blazeaid' );
		} catch ( \Throwable $blazeaid_e ) {
			unset( $blazeaid_e ); // Action Scheduler tables gone: nothing to cancel.
		}
	}

	delete_transient( 'blazeaid_scoring_progress' );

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

	// Transient-backed throttles, daily caps, the probe cache and the schema
	// retry marker: delete them now rather than waiting for expiry (the
	// timeout rows would otherwise linger until the next cron sweep).
	// esc_like() turns every underscore in the prefix into an explicit `\_`
	// so LIKE does not treat it as a wildcard.
	$blazeaid_transient_like = $wpdb->esc_like( '_transient_blazeaid_' ) . '%';
	$blazeaid_timeout_like   = $wpdb->esc_like( '_transient_timeout_blazeaid_' ) . '%';
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$blazeaid_transient_like,
			$blazeaid_timeout_like
		)
	);
}

if ( is_multisite() ) {
	$blazeaid_site_ids = get_sites(
		[
			'fields'  => 'ids',
			'number'  => 0,
			'deleted' => 0,
		]
	);
	foreach ( (array) $blazeaid_site_ids as $blazeaid_site_id ) {
		switch_to_blog( (int) $blazeaid_site_id );
		blazeaid_uninstall_site();
		restore_current_blog();
	}
} else {
	blazeaid_uninstall_site();
}

wp_cache_flush();
