<?php

namespace BlazeAiDiscovery\Scoring\Criteria;

defined( 'ABSPATH' ) || exit;

class IdentifierPresence implements CriterionInterface {

	public function max_points(): int {
		return 10;
	}

	public function name(): string {
		return 'Product Identifiers';
	}

	public function evaluate( \WC_Product $product ): array {
		$issues = [];
		$score  = 0;

		$sku = $product->get_sku();
		if ( ! empty( $sku ) ) {
			$score += 5;
		} else {
			$issues[] = [
				'severity' => 'warning',
				'message'  => __( 'No SKU set. Add a unique SKU for better AI product matching.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		// Check for GTIN/UPC/EAN in meta fields.
		$gtin = self::detect_gtin( $product );
		if ( ! empty( $gtin ) ) {
			$score += 5;
		} else {
			$issues[] = [
				'severity' => 'info',
				'message'  => __( 'No GTIN/UPC/EAN found. Global identifiers significantly improve AI product matching and Google Merchant Center eligibility.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return compact( 'score', 'issues' );
	}

	/**
	 * Detect GTIN from various meta fields and plugins.
	 *
	 * @param \WC_Product $product The product.
	 * @return string GTIN value or empty.
	 */
	public static function detect_gtin( \WC_Product $product ): string {
		$product_id = $product->get_id();

		// WooCommerce native GTIN field. The getter only exists from WC 9.2;
		// on 8.0-9.1 an unguarded call fatals every product page and save.
		if ( method_exists( $product, 'get_global_unique_id' ) ) {
			$gtin = $product->get_global_unique_id();
			if ( ! empty( $gtin ) ) {
				return (string) $gtin;
			}
		}

		// Common meta keys from various plugins. `_global_unique_id` is the
		// meta WC 9.2+ stores the native field in, so a store that ran a newer
		// WooCommerce (or a migration that wrote it directly) keeps its GTINs
		// on an older core too.
		$meta_keys = [
			'_global_unique_id',
			'_gtin',
			'gtin',
			'_wpm_gtin_code',      // Product GTIN for WooCommerce.
			'hwp_product_gtin',    // JEEB/Flavor.
			'_ean',
			'ean',
			'_upc',
			'upc',
			'_isbn',
			'isbn',
			'_mpn',
			'mpn',
		];

		foreach ( $meta_keys as $key ) {
			$value = get_post_meta( $product_id, $key, true );
			if ( ! empty( $value ) ) {
				return (string) $value;
			}
		}

		return '';
	}
}
