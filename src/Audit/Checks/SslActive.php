<?php

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

class SslActive implements CheckInterface {

	public function name(): string {
		return __( 'SSL Certificate', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		$forwarded_proto = isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) : '';
		$site_uses_https = 0 === strpos( home_url(), 'https://' );

		if ( is_ssl() || 'https' === $forwarded_proto || $site_uses_https ) {
			return [
				'status'  => 'pass',
				'message' => __( 'SSL is active. Secure connections enabled.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return [
			'status'  => 'fail',
			'message' => __( 'SSL is not active. AI agents and search engines require HTTPS for secure data exchange.', 'blaze-ai-discovery-for-woocommerce' ),
		];
	}
}
