<?php
/**
 * Schema augmentation via WooCommerce native structured data filters.
 *
 * Used when no SEO plugin is active and WooCommerce handles Product schema.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Schema\Strategies;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Schema\Builders\ProductSchemaBuilder;

class WooCommerceNativeStrategy implements StrategyInterface {

	public function register(): void {
		add_filter( 'woocommerce_structured_data_product', [ $this, 'augment' ], 20, 2 );
	}

	/**
	 * Augment WooCommerce's native Product structured data.
	 *
	 * @param array       $markup  Product schema markup.
	 * @param \WC_Product $product The product.
	 * @return array Modified markup.
	 */
	public function augment( array $markup, \WC_Product $product ): array {
		$additions = ProductSchemaBuilder::build( $product, $markup );

		$offer_additions = $additions['_offer_additions'] ?? [];
		unset( $additions['_offer_additions'] );

		foreach ( $additions as $key => $value ) {
			if ( ! isset( $markup[ $key ] ) || ( is_string( $markup[ $key ] ) && empty( $markup[ $key ] ) ) ) {
				$markup[ $key ] = $value;
			}
		}

		// Augment offers.
		if ( ! empty( $offer_additions ) && isset( $markup['offers'] ) ) {
			if ( is_array( $markup['offers'] ) ) {
				foreach ( $markup['offers'] as &$offer ) {
					if ( is_array( $offer ) ) {
						$offer = array_merge( $offer, $offer_additions );
					}
				}
			}
		}

		return $markup;
	}
}
