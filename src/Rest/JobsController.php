<?php
/**
 * REST routes for background-queue health and on-demand processing.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Jobs\QueueHealth;

class JobsController {

	/** Seconds run_now() spends processing before it answers. */
	public const RUN_BUDGET_SECONDS = 20;

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		$ns = 'blazeaid/v1';

		register_rest_route( $ns, '/jobs/health', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'health' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( $ns, '/jobs/run-now', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'run_now' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );
	}

	public function check_permission(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Is the queue moving? Pending count and age, recent failures with their
	 * log line, and the two WP-Cron constants.
	 */
	public function health(): \WP_REST_Response {
		return new \WP_REST_Response( QueueHealth::health() );
	}

	/**
	 * Process the plugin's due actions on this request (bounded).
	 */
	public function run_now(): \WP_REST_Response {
		return new \WP_REST_Response( QueueHealth::run_due_now( self::RUN_BUDGET_SECONDS ) );
	}
}
