<?php

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

class WooCommerceVersion implements CheckInterface {

	public function name(): string {
		return __( 'WooCommerce Version', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		if ( ! defined( 'WC_VERSION' ) ) {
			return [
				'status'  => 'fail',
				'message' => __( 'WooCommerce is not active.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		if ( version_compare( WC_VERSION, '8.0', '>=' ) ) {
			return [
				'status'  => 'pass',
				'message' => sprintf(
					/* translators: %s: WooCommerce version */
					__( 'WooCommerce %s — compatible.', 'blaze-ai-discovery-for-woocommerce' ),
					WC_VERSION
				),
			];
		}

		return [
			'status'  => 'warning',
			'message' => sprintf(
				/* translators: %s: WooCommerce version */
				__( 'WooCommerce %s detected. Version 8.0+ recommended for best compatibility.', 'blaze-ai-discovery-for-woocommerce' ),
				WC_VERSION
			),
		];
	}
}
