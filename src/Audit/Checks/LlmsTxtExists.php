<?php

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

class LlmsTxtExists implements CheckInterface {

	public function name(): string {
		return __( 'llms.txt File', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		$url      = home_url( '/llms.txt' );
		$response = wp_remote_get( $url, [
			'timeout'   => 10,
			'sslverify' => false,
		] );

		if ( is_wp_error( $response ) ) {
			return [
				'status'  => 'warning',
				'message' => __( 'Could not check for llms.txt. This file helps AI crawlers understand your store.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		$code = wp_remote_retrieve_response_code( $response );

		if ( 200 === $code ) {
			return [
				'status'  => 'pass',
				'message' => __( 'llms.txt is being served. AI crawlers can find key information about your store.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return [
			'status'  => 'info',
			'message' => __( 'No llms.txt file found. Enable the llms.txt feature in AI Discovery settings to help AI crawlers understand your store.', 'blaze-ai-discovery-for-woocommerce' ),
		];
	}
}
