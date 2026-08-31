<?php

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Audit\CrawlerAccess\SelfFetch;

class LlmsTxtExists implements CheckInterface {

	public function name(): string {
		return __( 'llms.txt File', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		$url      = home_url( '/llms.txt' );
		$response = wp_remote_get( $url, [
			'timeout' => 10,
		] );

		if ( is_wp_error( $response ) ) {
			return [
				'status'  => 'warning',
				'message' => __( 'Could not check for llms.txt. This file helps AI crawlers understand your store.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		// 401/403/407/429/5xx or a bot challenge: the file may well be served,
		// the plugin's own request just could not get to it.
		$unverifiable = SelfFetch::unverifiable( $response );
		if ( null !== $unverifiable ) {
			return [
				'status'  => 'warning',
				'message' => SelfFetch::unverifiable_message( $unverifiable ),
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
