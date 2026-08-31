<?php
/**
 * Detects which SEO/schema plugin owns Product schema output.
 *
 * Only the Yoast WooCommerce SEO add-on and Rank Math (with its WooCommerce
 * module) replace WooCommerce's native WC_Structured_Data; Yoast free does not.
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
	 * Test seam: when non-null, used instead of the live environment.
	 *
	 * @var array|null
	 */
	public static $environment_override = null;

	/**
	 * What is installed, as booleans. Product-schema OWNERSHIP is decided in detect().
	 */
	protected static function environment(): array {
		if ( null !== self::$environment_override ) {
			return self::$environment_override;
		}
		return [
			'yoast'              => defined( 'WPSEO_VERSION' ),
			'yoast_woo'          => defined( 'WPSEO_WOO_VERSION' ) || class_exists( 'WPSEO_WooCommerce_Schema' ),
			'rank_math'          => defined( 'RANK_MATH_VERSION' ),
			'schema_pro'         => class_exists( 'Schema_Pro_Core' ) || defined( 'BSF_SCHEMAS_VERSION' ),
			'wc_structured_data' => class_exists( 'WC_Structured_Data' ),
		];
	}

	/**
	 * Detect which schema system is active.
	 *
	 * @return string One of the class constants.
	 */
	public static function detect(): string {
		$env = self::environment();

		// Yoast owns Product schema only with the WooCommerce SEO add-on.
		// Yoast free leaves WooCommerce's own Product JSON-LD in place (adm-F6).
		if ( $env['yoast'] && $env['yoast_woo'] ) {
			return self::YOAST;
		}

		if ( $env['rank_math'] ) {
			return self::RANK_MATH;
		}

		if ( $env['schema_pro'] ) {
			return self::SCHEMA_PRO;
		}

		if ( $env['wc_structured_data'] ) {
			return self::WOOCOMMERCE_NATIVE;
		}

		return self::STANDALONE;
	}

	/**
	 * Whether a given plugin/add-on is installed, independent of schema
	 * ownership. Reads the same environment array as detect() (including
	 * the test override), so callers never need defined() directly.
	 *
	 * @param string $flag One of the environment() array keys, e.g. 'yoast'.
	 */
	public static function installed( string $flag ): bool {
		$env = self::environment();

		return ! empty( $env[ $flag ] );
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
