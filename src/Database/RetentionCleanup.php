<?php
/**
 * Scheduled data retention enforcement.
 *
 * Attribution data (visits, attributed orders) and the crawler endpoint log
 * are deleted once older than the retention period, in batches of
 * BATCH_SIZE rows until nothing older remains or the run's time budget is
 * spent — a single capped delete cannot keep up with the daily write caps
 * (5,000 visits, 2,000 log rows).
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

	/** Rows per DELETE statement. */
	public const BATCH_SIZE = 1000;

	/** Seconds one cleanup run may spend deleting, across all tables. */
	public const TIME_BUDGET = 10.0;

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

	/**
	 * Delete everything older than the retention period from the tables
	 * under the policy, then trim audits to the last 10.
	 *
	 * @return array<string, int> Rows deleted per table.
	 */
	public function cleanup(): array {
		global $wpdb;

		$days      = (int) apply_filters( 'blazeaid_retention_days', self::DEFAULT_RETENTION_DAYS );
		$threshold = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );
		$start     = microtime( true );
		$deleted   = [];

		foreach ( self::retained_tables() as $table => $column ) {
			$deleted[ $table ] = $this->purge( $table, $column, $threshold, $start );
		}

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

		return $deleted;
	}

	/**
	 * Tables under the retention period and their timestamp column.
	 *
	 * @return array<string, string> Table name => datetime column.
	 */
	public static function retained_tables(): array {
		return [
			Tables::visits()       => 'visited_at',
			Tables::orders()       => 'attributed_at',
			Tables::endpoint_log() => 'requested_at',
		];
	}

	/**
	 * Delete rows older than $threshold in batches until none remain or
	 * the shared time budget (measured from $start) is used up.
	 *
	 * @return int Rows deleted.
	 */
	private function purge( string $table, string $column, string $threshold, float $start ): int {
		global $wpdb;

		$total = 0;
		do {
			$deleted = $wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE %i < %s LIMIT %d',
					$table,
					$column,
					$threshold,
					self::BATCH_SIZE
				)
			);
			$deleted = is_int( $deleted ) ? $deleted : 0; // false on error: stop.
			$total  += $deleted;
		} while ( self::BATCH_SIZE === $deleted && ( microtime( true ) - $start ) < $this->time_budget() );

		return $total;
	}

	/**
	 * Seam for tests: seconds a run may spend deleting.
	 */
	protected function time_budget(): float {
		return self::TIME_BUDGET;
	}
}
