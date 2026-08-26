<?php

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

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

	public function run_audit(): \WP_REST_Response {
		$runner = new AuditRunner();
		$result = $runner->run();
		return new \WP_REST_Response( $result );
	}
}
