<?php

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Audit\CrawlerAccess\SelfFetch;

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

		// 401/403/407/429/5xx or a bot challenge: the edge answered, not
		// WordPress, so nothing is known about the REST API itself.
		$unverifiable = SelfFetch::unverifiable( $response );
		if ( null !== $unverifiable ) {
			return [
				'status'  => 'warning',
				'message' => SelfFetch::unverifiable_message( $unverifiable ),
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
