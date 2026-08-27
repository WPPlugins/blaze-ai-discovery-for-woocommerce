<?php
/**
 * REST routes for cloud consent.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Cloud\Consent;

class CloudController {

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		register_rest_route( 'blazeaid/v1', '/cloud/consent', [
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_consent' ],
				'permission_callback' => [ $this, 'check_permission' ],
			],
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'set_consent' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => [
					'granted' => [
						'required'          => true,
						'type'              => 'boolean',
						'sanitize_callback' => 'rest_sanitize_boolean',
					],
				],
			],
		] );
	}

	public function check_permission(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	public function get_consent(): \WP_REST_Response {
		return new \WP_REST_Response( Consent::state() );
	}

	public function set_consent( \WP_REST_Request $request ): \WP_REST_Response {
		if ( $request->get_param( 'granted' ) ) {
			Consent::grant( get_current_user_id() );
		} else {
			Consent::revoke( get_current_user_id() );
		}
		return new \WP_REST_Response( Consent::state() );
	}
}
