<?php
/**
 * Public site-verification ping route.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Cloud\SiteToken;

class PingController {

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		register_rest_route( 'blazeaid/v1', '/ping', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'ping' ],
			'permission_callback' => '__return_true',
		] );
	}

	/**
	 * Public, no-PII identity check used by the cloud service to verify
	 * that a domain is actually running this plugin.
	 */
	public function ping(): \WP_REST_Response {
		$response = new \WP_REST_Response( [
			'plugin'  => 'blazeaid',
			'version' => defined( 'BLAZEAID_VERSION' ) ? BLAZEAID_VERSION : '',
			'token'   => SiteToken::get(),
		] );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}
}
