<?php
/**
 * REST route recording onboarding events (modal shown / dismissed / reminder shown).
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Onboarding\Onboarding;

class OnboardingController {

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		register_rest_route( 'blazeaid/v1', '/onboarding', [
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'record_event' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => [
					'event' => [
						'required'          => true,
						'type'              => 'string',
						'enum'              => Onboarding::EVENTS,
						'sanitize_callback' => 'sanitize_key',
					],
				],
			],
		] );
	}

	public function check_permission(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function record_event( \WP_REST_Request $request ) {
		$event = (string) $request->get_param( 'event' );
		if ( ! in_array( $event, Onboarding::EVENTS, true ) ) {
			return new \WP_Error( 'blazeaid_bad_event', __( 'Unknown onboarding event.', 'blaze-ai-discovery-for-woocommerce' ), [ 'status' => 400 ] );
		}

		return new \WP_REST_Response( Onboarding::record( $event, BLAZEAID_VERSION ) );
	}
}
