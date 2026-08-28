<?php

namespace BlazeAiDiscovery\MerchantCenter;

defined( 'ABSPATH' ) || exit;

class GooglePluginDetector {

	/**
	 * Check if Google for WooCommerce (Google Listings & Ads) is active.
	 */
	public static function is_active(): bool {
		return class_exists( 'Automattic\WooCommerce\GoogleListingsAndAds\PluginFactory' )
			|| defined( 'WC_GLA_VERSION' );
	}

	/**
	 * Check if the older Google product feed integration is active.
	 */
	public static function has_google_analytics(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( 'woocommerce-google-analytics-integration/woocommerce-google-analytics-integration.php' );
	}

	/**
	 * Get status summary.
	 */
	public static function status(): array {
		return [
			'google_for_woo'    => self::is_active(),
			'google_analytics'  => self::has_google_analytics(),
		];
	}
}
