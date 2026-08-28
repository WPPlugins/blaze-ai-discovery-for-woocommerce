<?php

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Audit\AuditModule;
use BlazeAiDiscovery\Audit\AuditRunner;

class AuditController {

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
	 * Falls back to the inline run (200 with the results) when Action
	 * Scheduler is unavailable.
	 */
	public function run_audit(): \WP_REST_Response {
		if ( $this->scheduler_available() ) {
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

		$runner = new AuditRunner();
		$result = $runner->run();
		return new \WP_REST_Response( $result );
	}

	/**
	 * Seam for tests: whether Action Scheduler's enqueue/lookup functions exist.
	 */
	protected function scheduler_available(): bool {
		return function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_has_scheduled_action' );
	}
}
