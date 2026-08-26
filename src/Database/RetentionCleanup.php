<?php
/**
 * Scheduled data retention enforcement.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Database;

defined( 'ABSPATH' ) || exit;

class RetentionCleanup {

	private const HOOK = 'blazeaid_retention_cleanup';

	/**
	 * Default retention period in days.
	 */
	private const DEFAULT_RETENTION_DAYS = 90;

	public function register(): void {
		add_action( self::HOOK, [ $this, 'cleanup' ] );
	}

	public function schedule(): void {
		if ( false === as_has_scheduled_action( self::HOOK ) ) {
			as_schedule_recurring_action(
				strtotime( 'tomorrow 3:00am' ),
				DAY_IN_SECONDS,
				self::HOOK,
				[],
				'blazeaid'
			);
		}
	}

	public function cleanup(): void {
		global $wpdb;

		$days      = (int) apply_filters( 'blazeaid_retention_days', self::DEFAULT_RETENTION_DAYS );
		$threshold = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		// Clean visits.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE visited_at < %s LIMIT 1000',
				Tables::visits(),
				$threshold
			)
		);

		// Clean endpoint log.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE requested_at < %s LIMIT 1000',
				Tables::endpoint_log(),
				$threshold
			)
		);

		// Clean old audits (keep last 10).
		$keep_id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i ORDER BY run_at DESC LIMIT 1 OFFSET 9',
				Tables::audits()
			)
		);

		if ( $keep_id ) {
			$wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE id < %d',
					Tables::audits(),
					$keep_id
				)
			);
		}
	}
}
