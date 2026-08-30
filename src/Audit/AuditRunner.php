<?php
/**
 * Runs all store readiness checks and persists results.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Audit\Checks\CheckInterface;
use BlazeAiDiscovery\Database\Tables;

class AuditRunner {

	/**
	 * Run all audit checks and save results.
	 *
	 * @return array{results: array, overall_status: string}
	 */
	public function run(): array {
		$checks = [
			new Checks\WooCommerceVersion(),
			new Checks\SslActive(),
			new Checks\RestApiAccessible(),
			new Checks\ExistingSchema(),
			new Checks\ProductDataCompleteness(),
			new Checks\CoreWebVitals(),
			new Checks\GoogleForWoo(),
			new Checks\RobotsTxt(),
			new Checks\LlmsTxtExists(),
			new Checks\ExistingFeedPlugins(),
			new CrawlerAccess\CrawlerAccessCheck(),
		];

		/**
		 * Filter the list of audit checks before they run.
		 *
		 * @param CheckInterface[] $checks Check instances, in run order.
		 */
		$checks = apply_filters( 'blazeaid_audit_checks', $checks );

		$results = [];
		$worst   = 'pass';

		foreach ( $checks as $check ) {
			$result           = $check->run();
			$result['check']  = $check->name();
			$results[]        = $result;

			if ( 'fail' === $result['status'] ) {
				$worst = 'fail';
			} elseif ( 'warning' === $result['status'] && 'fail' !== $worst ) {
				$worst = 'warning';
			}
		}

		$audit = [
			'results'        => $results,
			'overall_status' => $worst,
		];

		$this->save( $audit );

		return $audit;
	}

	/**
	 * Get the most recent audit results.
	 *
	 * @return array|null
	 */
	public static function get_latest(): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i ORDER BY run_at DESC LIMIT 1",
				Tables::audits()
			)
		);

		if ( ! $row ) {
			return null;
		}

		return [
			'id'             => (int) $row->id,
			'run_at'         => $row->run_at,
			'results'        => json_decode( $row->results, true ) ?: [],
			'overall_status' => $row->overall_status,
		];
	}

	/**
	 * Save audit results to database.
	 */
	private function save( array $audit ): void {
		global $wpdb;

		$wpdb->insert(
			Tables::audits(),
			[
				'run_at'         => current_time( 'mysql', true ),
				'results'        => wp_json_encode( $audit['results'] ),
				'overall_status' => $audit['overall_status'],
			],
			[ '%s', '%s', '%s' ]
		);
	}
}
