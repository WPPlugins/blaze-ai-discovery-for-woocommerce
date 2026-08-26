<?php
/**
 * Audits product data quality for Google Merchant Center requirements.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\MerchantCenter;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Scoring\Criteria\BrandPresence;
use BlazeAiDiscovery\Scoring\Criteria\IdentifierPresence;

class DataQualityAuditor {

	/**
	 * Run the audit across all products.
	 *
	 * @return array{summary: array, products: array}
	 */
	public static function audit(): array {
		$products = wc_get_products( [
			'status' => 'publish',
			'limit'  => -1,
			'return' => 'objects',
		] );

		$total          = count( $products );
		$missing_gtin   = 0;
		$missing_brand  = 0;
		$missing_image  = 0;
		$missing_cat    = 0;
		$missing_desc   = 0;
		$product_issues = [];

		foreach ( $products as $product ) {
			$issues = [];

			if ( empty( IdentifierPresence::detect_gtin( $product ) ) ) {
				$missing_gtin++;
				$issues[] = 'gtin';
			}

			if ( empty( BrandPresence::detect_brand( $product ) ) ) {
				$missing_brand++;
				$issues[] = 'brand';
			}

			if ( ! $product->get_image_id() ) {
				$missing_image++;
				$issues[] = 'image';
			}

			$cats = wp_get_object_terms( $product->get_id(), 'product_cat', [ 'fields' => 'names' ] );
			if ( is_wp_error( $cats ) || empty( $cats ) || ( 1 === count( $cats ) && 'Uncategorized' === $cats[0] ) ) {
				$missing_cat++;
				$issues[] = 'category';
			}

			$desc = wp_strip_all_tags( $product->get_description() ?: $product->get_short_description() );
			if ( str_word_count( $desc ) < 10 ) {
				$missing_desc++;
				$issues[] = 'description';
			}

			if ( ! empty( $issues ) ) {
				$product_issues[] = [
					'product_id' => $product->get_id(),
					'name'       => $product->get_name(),
					'issues'     => $issues,
				];
			}
		}

		return [
			'summary' => [
				'total_products'  => $total,
				'missing_gtin'    => $missing_gtin,
				'missing_brand'   => $missing_brand,
				'missing_image'   => $missing_image,
				'missing_category' => $missing_cat,
				'short_description' => $missing_desc,
				'recommendations' => self::build_recommendations( $total, $missing_gtin, $missing_brand, $missing_image ),
			],
			'products' => $product_issues,
		];
	}

	/**
	 * Build actionable recommendations.
	 */
	private static function build_recommendations( int $total, int $gtin, int $brand, int $image ): array {
		$recs = [];

		if ( $gtin > 0 ) {
			$recs[] = sprintf(
				/* translators: %d: product count */
				__( 'Add GTINs to %d products. Google AI Mode strongly prefers products with verified identifiers.', 'blaze-ai-discovery-for-woocommerce' ),
				$gtin
			);
		}

		if ( $brand > 0 ) {
			$recs[] = sprintf(
				/* translators: %d: product count */
				__( 'Add brand names to %d products. Brand is required for most Google Merchant Center product categories.', 'blaze-ai-discovery-for-woocommerce' ),
				$brand
			);
		}

		if ( $image > 0 ) {
			$recs[] = sprintf(
				/* translators: %d: product count */
				__( '%d products have no image. Google Merchant Center requires at least one product image.', 'blaze-ai-discovery-for-woocommerce' ),
				$image
			);
		}

		if ( ! GooglePluginDetector::is_active() ) {
			$recs[] = __( 'Install Google for WooCommerce to sync products to Merchant Center automatically.', 'blaze-ai-discovery-for-woocommerce' );
		}

		return $recs;
	}
}
