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
			// detect() only routes here once the WooCommerce SEO add-on is
			// present (adm-F6); Yoast free is WOOCOMMERCE_NATIVE below.
			return [
				'status'  => 'pass',
				'message' => sprintf(
					/* translators: %s: plugin name */
					__( '%s with WooCommerce SEO add-on detected. We augment its Product schema with additional AI-relevant properties.', 'blaze-ai-discovery-for-woocommerce' ),
					$name
				),
			];
		}

		if ( CompatibilityDetector::RANK_MATH === $detected ) {
			return [
				'status'  => 'pass',
				'message' => __( 'Rank Math detected. We augment its schema output with additional AI-relevant properties. If Rank Math\'s product schema is turned off, enable it or WooCommerce\'s own markup so a Product block is printed.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		if ( CompatibilityDetector::STANDALONE === $detected ) {
			return [
				'status'  => 'warning',
				'message' => __( 'No SEO plugin detected. We generate standalone Product schema. Consider installing Yoast SEO or Rank Math for comprehensive site-wide schema.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		if ( CompatibilityDetector::WOOCOMMERCE_NATIVE === $detected && CompatibilityDetector::installed( 'yoast' ) ) {
			return [
				'status'  => 'pass',
				'message' => __( 'Yoast SEO is active without its WooCommerce SEO add-on, so WooCommerce prints your Product schema — we augment WooCommerce\'s output with AI-relevant properties. The add-on would give richer Product schema.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		if ( CompatibilityDetector::SCHEMA_PRO === $detected ) {
			return [
				'status'  => 'pass',
				'message' => __( 'Schema Pro detected. WooCommerce prints your Product schema and we augment it; Schema Pro\'s own Product schema, if enabled, should be turned off to avoid duplicates.', 'blaze-ai-discovery-for-woocommerce' ),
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
