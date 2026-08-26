<?php
/**
 * Schema augmentation via Yoast SEO filters.
 *
 * Uses wpseo_schema_product (priority 11) to add missing properties to the
 * existing Product node in Yoast's @graph. Never duplicates or replaces.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Schema\Strategies;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Schema\Builders\ProductSchemaBuilder;

class YoastStrategy implements StrategyInterface {

	public function register(): void {
		add_filter( 'wpseo_schema_product', [ $this, 'augment_product' ], 11 );
		add_filter( 'wpseo_schema_offer', [ $this, 'augment_offer' ], 11, 3 );
	}

	/**
	 * Add missing properties to Yoast's Product schema node.
	 *
	 * @param array $data Yoast Product schema array.
	 * @return array Modified Product schema.
	 */
	public function augment_product( array $data ): array {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return $data;
		}

		$product = wc_get_product( get_the_ID() );
		if ( ! $product ) {
			return $data;
		}

		$additions = ProductSchemaBuilder::build( $product, $data );

		// Remove internal keys before merging.
		$offer_additions = $additions['_offer_additions'] ?? [];
		unset( $additions['_offer_additions'] );

		// Merge only missing properties.
		foreach ( $additions as $key => $value ) {
			if ( ! isset( $data[ $key ] ) || ( is_string( $data[ $key ] ) && empty( $data[ $key ] ) ) ) {
				$data[ $key ] = $value;
			}
		}

		return $data;
	}

	/**
	 * Add missing properties to Yoast's Offer schema.
	 *
	 * @param array       $offer     Offer schema array.
	 * @param mixed       $variation Product variation (or null).
	 * @param \WC_Product $product   The product.
	 * @return array Modified Offer schema.
	 */
	public function augment_offer( array $offer, $variation, $product ): array {
		if ( empty( $offer['itemCondition'] ) ) {
			$offer['itemCondition'] = 'https://schema.org/NewCondition';
		}

		if ( empty( $offer['priceValidUntil'] ) ) {
			// Set to end of current year or sale end date.
			$sale_end = $product->get_date_on_sale_to();
			if ( $sale_end ) {
				$offer['priceValidUntil'] = $sale_end->date( 'Y-m-d' );
			} else {
				$offer['priceValidUntil'] = gmdate( 'Y-12-31' );
			}
		}

		return $offer;
	}
}
