<?php

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

class GoogleForWoo implements CheckInterface {

	public function name(): string {
		return __( 'Google for WooCommerce', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		if ( class_exists( 'Automattic\WooCommerce\GoogleListingsAndAds\PluginFactory' ) || defined( 'WC_GLA_VERSION' ) ) {
			return [
				'status'  => 'pass',
				'message' => __( 'Google for WooCommerce is installed. Your products can appear in Google AI Mode via Merchant Center.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		$install_link = 'https://woocommerce.com/products/google-listings-and-ads/';

		// Check for older Google product feed plugins.
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( is_plugin_active( 'woocommerce-google-analytics-integration/woocommerce-google-analytics-integration.php' ) ) {
			return [
				'status'  => 'warning',
				'message' => __( 'Google Analytics integration found, but Google for WooCommerce (Merchant Center) is not installed.', 'blaze-ai-discovery-for-woocommerce' ),
				'link'    => [
					'url'   => $install_link,
					'label' => __( 'Install Google for WooCommerce', 'blaze-ai-discovery-for-woocommerce' ),
				],
			];
		}

		return [
			'status'  => 'warning',
			'message' => __( 'Google for WooCommerce is not installed. Google AI Mode pulls product data from Merchant Center.', 'blaze-ai-discovery-for-woocommerce' ),
			'link'    => [
				'url'   => $install_link,
				'label' => __( 'Install Google for WooCommerce', 'blaze-ai-discovery-for-woocommerce' ),
			],
		];
	}
}
