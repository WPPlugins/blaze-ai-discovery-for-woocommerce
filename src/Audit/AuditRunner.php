<?php
/**
 * Runs all store readiness checks and persists results.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Audit\Checks\CheckInterface;
use BlazeAiDiscovery\Cloud\CloudClient;
use BlazeAiDiscovery\Database\Tables;

class AuditRunner {

	/**
	 * Seconds the cloud checks (Core Web Vitals, the outside-in crawler
	 * probe) may spend together when the audit runs on a request thread
	 * (POST /audit/run { force: true }). Two 25 s cloud timeouts in a row
	 * blew past 60 s proxies; local checks run in full, cloud rows that do
	 * not fit come back `pending` and the queued background audit fills
	 * them in.
	 */
	public const INLINE_CLOUD_BUDGET = 12;

	/** Row status for a cloud check that did not finish within the budget. */
	public const STATUS_PENDING = 'pending';

	/**
	 * Run all audit checks and save results.
	 *
	 * @param array{cloud_budget?: float|int} $options `cloud_budget`: seconds the cloud calls may take in total (default: unbounded, 25 s per call).
	 * @return array{results: array, overall_status: string, pending: bool}
	 */
	public function run( array $options = [] ): array {
		$budget = isset( $options['cloud_budget'] ) && is_numeric( $options['cloud_budget'] )
			? (float) $options['cloud_budget']
			: null;

		// The budget clock starts at the first cloud call, not now: the
		// local checks (two loopback fetches, up to 10 s each on a slow
		// host) run first and must not spend the cloud checks' seconds.
		CloudClient::set_budget( $budget );

		try {
			return $this->run_checks( null !== $budget );
		} finally {
			CloudClient::set_budget( null );
		}
	}

	/**
	 * @param bool $budgeted Whether the cloud calls share a request budget.
	 * @return array{results: array, overall_status: string, pending: bool}
	 */
	private function run_checks( bool $budgeted ): array {
		$checks = [
			new Checks\WooCommerceVersion(),
			new Checks\StoreVisibility(),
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
		$pending = false;

		foreach ( $checks as $check ) {
			// The budget-exhausted flag is read per check.
			CloudClient::clear_budget_exhausted();

			$result = $this->run_check( $check );

			if ( $budgeted && CloudClient::budget_exhausted() && self::STATUS_PENDING !== $result['status'] ) {
				$result = self::as_pending( $result );
			}

			$result['check'] = $check->name();
			if ( self::STATUS_PENDING === $result['status'] ) {
				$result['pending'] = true;
				$pending           = true;
			}
			$results[] = $result;

			if ( 'fail' === $result['status'] ) {
				$worst = 'fail';
			} elseif ( 'warning' === $result['status'] && 'fail' !== $worst ) {
				$worst = 'warning';
			}
		}

		$audit = [
			'results'        => $results,
			'overall_status' => $worst,
			'pending'        => $pending,
		];

		$this->save( $audit );

		return $audit;
	}

	/**
	 * A check whose cloud call was skipped or cut short by the request
	 * budget: keep whatever it gathered locally, but the row is `pending`
	 * — the background audit replaces it — rather than a warning that
	 * reads like a verdict.
	 *
	 * @param array{status: string, message: string} $result The check's own result.
	 * @return array{status: string, message: string}
	 */
	public static function as_pending( array $result ): array {
		$result['status']  = self::STATUS_PENDING;
		$result['message'] = __( 'Cloud check still running — this row will update when the background audit finishes.', 'blaze-ai-discovery-for-woocommerce' );

		return $result;
	}

	/**
	 * @param array $audit An audit as returned by run() or get_latest().
	 */
	public static function has_pending( array $audit ): bool {
		foreach ( $audit['results'] ?? [] as $row ) {
			if ( is_array( $row ) && self::STATUS_PENDING === ( $row['status'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Run one check. A check that throws (a fatal inside a probe, a missing
	 * WooCommerce function on an old install) becomes a 'fail' row with a
	 * short message instead of killing the whole audit — and, when the audit
	 * runs on Action Scheduler, instead of a failed action nobody sees.
	 *
	 * @return array{status: string, message: string}
	 */
	private function run_check( CheckInterface $check ): array {
		try {
			$result = $check->run();
		} catch ( \Throwable $e ) {
			return [
				'status'  => 'fail',
				'message' => sprintf(
					/* translators: 1: error class, 2: error message */
					__( 'This check could not run: %1$s — %2$s', 'blaze-ai-discovery-for-woocommerce' ),
					( new \ReflectionClass( $e ) )->getShortName(),
					function_exists( 'mb_substr' ) ? mb_substr( $e->getMessage(), 0, 200 ) : substr( $e->getMessage(), 0, 200 )
				),
			];
		}

		if ( ! is_array( $result ) || ! isset( $result['status'] ) ) {
			return [
				'status'  => 'fail',
				'message' => __( 'This check returned no result.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return $result;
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

		$audit = [
			'id'             => (int) $row->id,
			'run_at'         => $row->run_at,
			'results'        => json_decode( $row->results, true ) ?: [],
			'overall_status' => $row->overall_status,
		];

		$audit['pending'] = self::has_pending( $audit );

		return $audit;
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
