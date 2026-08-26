<?php

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\MerchantCenter\DataQualityAuditor;
use BlazeAiDiscovery\MerchantCenter\GooglePluginDetector;

class MerchantCenterController {

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		register_rest_route( 'blazeaid/v1', '/merchant-center/audit', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_audit' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( 'blazeaid/v1', '/merchant-center/status', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_status' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );
	}

	public function check_permission(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	public function get_audit(): \WP_REST_Response {
		return new \WP_REST_Response( DataQualityAuditor::audit() );
	}

	public function get_status(): \WP_REST_Response {
		return new \WP_REST_Response( GooglePluginDetector::status() );
	}
}
