<?php

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

class RestApiAccessible implements CheckInterface {

	public function name(): string {
		return __( 'REST API', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		// Probe the public REST index. No credentials are forwarded: we only
		// need to know whether the REST API answers at all.
		$url      = rest_url();
		$response = wp_remote_get( $url, [ 'timeout' => 10 ] );

		if ( is_wp_error( $response ) ) {
			return [
				'status'  => 'warning',
				'message' => sprintf(
					/* translators: %s: error message */
					__( 'REST API may not be accessible: %s. Some features depend on the REST API.', 'blaze-ai-discovery-for-woocommerce' ),
					$response->get_error_message()
				),
			];
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 500 ) {
			return [
				'status'  => 'pass',
				'message' => __( 'REST API is accessible.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return [
			'status'  => 'warning',
			'message' => sprintf(
				/* translators: %d: HTTP status code */
				__( 'REST API returned status %d. Check if REST API is disabled by a security plugin.', 'blaze-ai-discovery-for-woocommerce' ),
				$code
			),
		];
	}
}
