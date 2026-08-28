<?php
/**
 * REST routes for the AI Visibility page.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Cloud\Consent;
use BlazeAiDiscovery\Cloud\PayloadCache;
use BlazeAiDiscovery\Cloud\VisibilityClient;
use BlazeAiDiscovery\Cloud\VisibilityModule;

class VisibilityController {

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		$ns = 'blazeaid/v1';

		register_rest_route( $ns, '/visibility', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_visibility' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( $ns, '/visibility/refresh', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'refresh' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );
	}

	public function check_permission(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Cached payload only. With consent and an empty cache a background
	 * refresh is queued (once) and the client polls until `ready`. Never
	 * calls the cloud on the request thread.
	 *
	 * state: consent_off | ready | pending | empty (no scheduler, nothing queued).
	 */
	public function get_visibility(): \WP_REST_Response {
		if ( ! Consent::granted() ) {
			return new \WP_REST_Response(
				[
					'consent' => false,
					'payload' => null,
					'state'   => 'consent_off',
				]
			);
		}

		$payload = VisibilityClient::cached();
		if ( null !== $payload ) {
			return new \WP_REST_Response(
				[
					'consent' => true,
					'payload' => $payload,
					'state'   => 'ready',
				]
			);
		}

		$queued = $this->scheduler_available() && VisibilityModule::enqueue_refresh();

		return new \WP_REST_Response(
			[
				'consent' => true,
				'payload' => null,
				'state'   => $queued ? 'pending' : 'empty',
			]
		);
	}

	/**
	 * Drop the cached payload and queue a fresh fetch (202 {queued:true}).
	 * Without Action Scheduler the refresh runs inline and the result is
	 * returned (200), the same fallback the audit re-run uses.
	 */
	public function refresh(): \WP_REST_Response {
		if ( ! Consent::granted() ) {
			return new \WP_REST_Response(
				[
					'queued' => false,
					'state'  => 'consent_off',
				],
				403
			);
		}

		PayloadCache::delete( VisibilityClient::CACHE_KEY );

		if ( $this->scheduler_available() ) {
			VisibilityModule::enqueue_refresh();
			return new \WP_REST_Response( [ 'queued' => true ], 202 );
		}

		return new \WP_REST_Response(
			[
				'queued'  => false,
				'payload' => VisibilityClient::refresh(),
			]
		);
	}

	/**
	 * Seam for tests: whether Action Scheduler's enqueue/lookup functions exist.
	 */
	protected function scheduler_available(): bool {
		return function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_has_scheduled_action' );
	}
}
