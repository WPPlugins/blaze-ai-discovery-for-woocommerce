<?php
/**
 * Detects which SEO/schema plugin owns Product schema output.
 *
 * Only ONE system owns Product schema at a time (Yoast and Rank Math both
 * disable WooCommerce's native WC_Structured_Data when active).
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Schema;

defined( 'ABSPATH' ) || exit;

class CompatibilityDetector {

	public const YOAST              = 'yoast';
	public const RANK_MATH          = 'rank_math';
	public const SCHEMA_PRO         = 'schema_pro';
	public const WOOCOMMERCE_NATIVE = 'woocommerce';
	public const STANDALONE         = 'standalone';

	/**
	 * Detect which schema system is active.
	 *
	 * @return string One of the class constants.
	 */
	public static function detect(): string {
		// Priority order: Yoast > Rank Math > Schema Pro > WooCommerce native > standalone.
		if ( defined( 'WPSEO_VERSION' ) ) {
			return self::YOAST;
		}

		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return self::RANK_MATH;
		}

		if ( class_exists( 'Schema_Pro_Core' ) || defined( 'BSF_SCHEMAS_VERSION' ) ) {
			return self::SCHEMA_PRO;
		}

		if ( class_exists( 'WC_Structured_Data' ) ) {
			return self::WOOCOMMERCE_NATIVE;
		}

		return self::STANDALONE;
	}

	/**
	 * Get human-readable name of the detected system.
	 */
	public static function name(): string {
		$names = [
			self::YOAST              => 'Yoast SEO',
			self::RANK_MATH          => 'Rank Math',
			self::SCHEMA_PRO         => 'Schema Pro',
			self::WOOCOMMERCE_NATIVE => 'WooCommerce (native)',
			self::STANDALONE         => 'None (standalone)',
		];

		return $names[ self::detect() ] ?? 'Unknown';
	}
}
