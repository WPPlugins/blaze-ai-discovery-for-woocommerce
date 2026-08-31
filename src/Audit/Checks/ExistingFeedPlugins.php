<?php

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

class ExistingFeedPlugins implements CheckInterface {

	public function name(): string {
		return __( 'Product Feed Plugins', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		$found = [];

		$plugins = [
			'woocommerce-product-feeds/woocommerce-gpf.php'           => 'WooCommerce Product Feeds',
			'product-feed-pro-for-woocommerce/woocommerce-sea.php'    => 'Product Feed PRO',
			'wp-product-feed-manager/wp-product-feed-manager.php'     => 'WP Product Feed Manager',
			'woo-product-feed-pro/woocommerce-sea.php'                => 'Product Feed PRO (alt)',
			'webappick-product-feed-for-woocommerce/woo-feed.php'     => 'CTX Feed',
			'pinterest-for-woocommerce/pinterest-for-woocommerce.php' => 'Pinterest for WooCommerce',
		];

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		foreach ( $plugins as $path => $name ) {
			if ( is_plugin_active( $path ) ) {
				$found[] = $name;
			}
		}

		if ( ! empty( $found ) ) {
			return [
				'status'  => 'pass',
				'message' => sprintf(
					/* translators: %s: comma-separated plugin names */
					__( 'Product feed plugins found: %s. These help distribute your products to shopping platforms.', 'blaze-ai-discovery-for-woocommerce' ),
					implode( ', ', $found )
				),
			];
		}

		return [
			'status'  => 'info',
			'message' => __( 'No product feed plugins detected.', 'blaze-ai-discovery-for-woocommerce' ),
			'link'    => [
				'url'   => admin_url( 'admin.php?page=blazeaid-feed' ),
				'label' => __( 'Use our ChatGPT feed export', 'blaze-ai-discovery-for-woocommerce' ),
			],
		];
	}
}
