<?php

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Schema\CompatibilityDetector;

class ExistingSchema implements CheckInterface {

	public function name(): string {
		return __( 'Schema Markup', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		$detected = CompatibilityDetector::detect();
		$name     = CompatibilityDetector::name();

		if ( CompatibilityDetector::YOAST === $detected ) {
			$has_woo_seo = defined( 'WPSEO_WOO_VERSION' );
			if ( $has_woo_seo ) {
				return [
					'status'  => 'pass',
					'message' => sprintf(
						/* translators: %s: plugin name */
						__( '%s with WooCommerce SEO add-on detected. We augment its Product schema with additional AI-relevant properties.', 'blaze-ai-discovery-for-woocommerce' ),
						$name
					),
				];
			}
			return [
				'status'  => 'pass',
				'message' => sprintf(
					/* translators: %s: plugin name */
					__( '%s detected. We augment its schema output. Consider adding Yoast WooCommerce SEO for richer Product schema.', 'blaze-ai-discovery-for-woocommerce' ),
					$name
				),
			];
		}

		if ( CompatibilityDetector::RANK_MATH === $detected ) {
			return [
				'status'  => 'pass',
				'message' => __( 'Rank Math detected. We augment its schema output with additional AI-relevant properties.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		if ( CompatibilityDetector::STANDALONE === $detected ) {
			return [
				'status'  => 'warning',
				'message' => __( 'No SEO plugin detected. We generate standalone Product schema. Consider installing Yoast SEO or Rank Math for comprehensive site-wide schema.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return [
			'status'  => 'pass',
			'message' => sprintf(
				/* translators: %s: plugin name */
				__( '%s detected. Schema integration active.', 'blaze-ai-discovery-for-woocommerce' ),
				$name
			),
		];
	}
}
