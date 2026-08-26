<?php

namespace BlazeAiDiscovery\Scoring\Criteria;

defined( 'ABSPATH' ) || exit;

class BrandPresence implements CriterionInterface {

	public function max_points(): int {
		return 10;
	}

	public function name(): string {
		return 'Brand';
	}

	public function evaluate( \WC_Product $product ): array {
		$issues = [];
		$score  = 0;
		$brand  = self::detect_brand( $product );

		if ( ! empty( $brand ) ) {
			$score = 10;
		} else {
			$issues[] = [
				'severity' => 'warning',
				'message'  => __( 'No brand name found. AI agents use brand to match product recommendations. Add a brand via product attributes, a brand taxonomy, or a custom field.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return compact( 'score', 'issues' );
	}

	/**
	 * Auto-detect brand from various WooCommerce sources.
	 *
	 * @param \WC_Product $product The product.
	 * @return string Brand name or empty string.
	 */
	public static function detect_brand( \WC_Product $product ): string {
		$product_id = $product->get_id();

		// 1. Yoast WooCommerce SEO brand (wpseo_brand taxonomy or setting).
		$yoast_brand = self::get_yoast_brand( $product_id );
		if ( ! empty( $yoast_brand ) ) {
			return $yoast_brand;
		}

		// 2. Product brand taxonomy (used by some plugins).
		foreach ( [ 'product_brand', 'brand', 'pa_brand' ] as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				$terms = wp_get_object_terms( $product_id, $tax, [ 'fields' => 'names' ] );
				if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
					return $terms[0];
				}
			}
		}

		// 3. Product attribute named "brand".
		$attributes = $product->get_attributes();
		foreach ( $attributes as $key => $attr ) {
			$name = is_object( $attr ) ? $attr->get_name() : $key;
			if ( false !== stripos( $name, 'brand' ) || false !== stripos( $name, 'manufacturer' ) ) {
				if ( is_object( $attr ) && method_exists( $attr, 'get_options' ) ) {
					$opts = $attr->get_options();
					if ( ! empty( $opts ) ) {
						// Taxonomy attribute.
						if ( $attr->is_taxonomy() ) {
							$term = get_term( $opts[0] );
							return ! is_wp_error( $term ) ? $term->name : '';
						}
						return $opts[0];
					}
				}
			}
		}

		// 4. Custom field.
		foreach ( [ '_brand', 'brand', '_manufacturer', 'manufacturer' ] as $meta_key ) {
			$value = get_post_meta( $product_id, $meta_key, true );
			if ( ! empty( $value ) ) {
				return (string) $value;
			}
		}

		return '';
	}

	/**
	 * Get brand from Yoast WooCommerce SEO settings.
	 */
	private static function get_yoast_brand( int $product_id ): string {
		// Yoast WooCommerce SEO uses a configurable taxonomy for brand.
		$brand_tax = get_option( 'wpseo_woo', [] );
		$brand_tax = $brand_tax['dbfields_brand'] ?? '';

		if ( ! empty( $brand_tax ) && taxonomy_exists( $brand_tax ) ) {
			$terms = wp_get_object_terms( $product_id, $brand_tax, [ 'fields' => 'names' ] );
			if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
				return $terms[0];
			}
		}

		return '';
	}
}
