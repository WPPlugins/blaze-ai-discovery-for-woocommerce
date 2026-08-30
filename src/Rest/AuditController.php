<?php

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Audit\AuditModule;
use BlazeAiDiscovery\Audit\AuditRunner;

class AuditController {

	/** PHP time limit for a forced inline run: two self-fetches plus a 25 s cloud call. */
	public const INLINE_TIME_LIMIT = 90;

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		$ns = 'blazeaid/v1';

		register_rest_route( $ns, '/audit', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_audit' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( $ns, '/audit/run', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'run_audit' ],
			'permission_callback' => [ $this, 'check_permission' ],
			'args'                => [
				'force' => [
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Run the audit on this request instead of queueing it.',
				],
			],
		] );
	}

	public function check_permission(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	public function get_audit(): \WP_REST_Response {
		$latest = AuditRunner::get_latest();
		if ( ! $latest ) {
			return new \WP_REST_Response( [ 'message' => 'No audit has been run yet.' ], 404 );
		}
		return new \WP_REST_Response( $latest );
	}

	/**
	 * Re-run the audit. Two self-fetches plus a 25 s cloud call can exceed a
	 * PHP time limit, so the run is queued on Action Scheduler and the client
	 * polls GET /audit until run_at changes. Responds 202 {queued, latest}.
	 *
	 * `{ force: true }` runs it on this request regardless (200 with the
	 * results) — the way out when WP-Cron never processes the queue. The
	 * inline run also happens when Action Scheduler is unavailable.
	 *
	 * @param \WP_REST_Request|null $request Null only from direct callers (tests).
	 */
	public function run_audit( $request = null ): \WP_REST_Response {
		$force = is_object( $request ) && method_exists( $request, 'get_param' )
			? rest_sanitize_boolean( $request->get_param( 'force' ) )
			: false;

		if ( $force || ! $this->scheduler_available() ) {
			return new \WP_REST_Response( $this->run_inline( $force ) );
		}

		if ( ! as_has_scheduled_action( AuditModule::AUDIT_HOOK, null, AuditModule::AUDIT_GROUP ) ) {
			as_enqueue_async_action( AuditModule::AUDIT_HOOK, [], AuditModule::AUDIT_GROUP );
		}

		return new \WP_REST_Response(
			[
				'queued' => true,
				'latest' => AuditRunner::get_latest(),
			],
			202
		);
	}

	/**
	 * Run the audit on the request thread. A forced run raises the time
	 * limit where the host allows it and drops the still-pending queued
	 * copy of the action first, so the queue does not repeat this audit
	 * later. A copy already being processed by a cron run is not affected
	 * and may still finish; whichever run saves last is the latest audit.
	 *
	 * @return array{results: array, overall_status: string}
	 */
	private function run_inline( bool $force ): array {
		if ( $force ) {
			if ( function_exists( 'set_time_limit' ) ) {
				set_time_limit( self::INLINE_TIME_LIMIT );
			}
			if ( function_exists( 'as_unschedule_action' ) ) {
				as_unschedule_action( AuditModule::AUDIT_HOOK, [], AuditModule::AUDIT_GROUP );
			}
		}

		$runner = new AuditRunner();
		return $runner->run();
	}

	/**
	 * Seam for tests: whether Action Scheduler's enqueue/lookup functions exist.
	 */
	protected function scheduler_available(): bool {
		return function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_has_scheduled_action' );
	}
}
