<?php
/**
 * Schema augmentation via Rank Math filters.
 *
 * Uses rank_math/json_ld (priority 15) to modify the Product node.
 * Handles @graph structures, Rank Math's real flat keyed entity map
 * (@context/@graph are added after this filter runs), and single-object
 * structures.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Schema\Strategies;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Schema\Builders\ProductSchemaBuilder;

class RankMathStrategy implements StrategyInterface {

	public function register(): void {
		add_filter( 'rank_math/json_ld', [ $this, 'augment' ], 15, 2 );

		$module_on = false;
		if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) ) {
			$module_on = (bool) \RankMath\Helper::is_module_active( 'woocommerce' );
		}

		// Rank Math leaves WooCommerce's native Product block in place
		// unless its "Remove Schema.org Markup" toggle is on. We augment
		// the WC block only when Rank Math's WooCommerce module is off
		// (Rank Math then emits no Product node of its own); when the
		// module is on we never touch the WC block, so we don't extend a
		// duplicate-block configuration.
		if ( ! $module_on ) {
			add_filter( 'woocommerce_structured_data_product', [ new WooCommerceNativeStrategy(), 'augment' ], 20, 2 );
		}
	}

	/**
	 * Augment Rank Math's JSON-LD output.
	 *
	 * @param array $json_ld Entire JSON-LD structure.
	 * @param mixed $context Rank Math context.
	 * @return array Modified JSON-LD.
	 */
	public function augment( array $json_ld, $context = null ): array {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return $json_ld;
		}

		$product = wc_get_product( get_the_ID() );
		if ( ! $product ) {
			return $json_ld;
		}

		// Handle @graph structure.
		if ( isset( $json_ld['@graph'] ) && is_array( $json_ld['@graph'] ) ) {
			foreach ( $json_ld['@graph'] as &$node ) {
				if ( isset( $node['@type'] ) && $this->is_product_type( $node['@type'] ) ) {
					$node = $this->augment_product_node( $node, $product );
				}
			}
			return $json_ld;
		}

		// Rank Math passes a flat keyed map of entities and wraps it in
		// @context/@graph AFTER this filter (adm-F7). Augment any
		// Product-like value; leave every other entity untouched. Gated on
		// the payload itself not being a typed node — otherwise a single
		// Product node with a nested Product-like property (e.g.
		// isRelatedTo) would have only the nested node augmented here,
		// short-circuiting before the top-level node is ever touched.
		if ( ! isset( $json_ld['@type'] ) ) {
			$augmented = false;
			foreach ( $json_ld as $key => $value ) {
				if ( is_array( $value ) && isset( $value['@type'] ) && $this->is_product_type( $value['@type'] ) ) {
					$json_ld[ $key ] = $this->augment_product_node( $value, $product );
					$augmented       = true;
				}
			}
			if ( $augmented ) {
				return $json_ld;
			}
		}

		// Handle single Product object.
		if ( isset( $json_ld['@type'] ) && $this->is_product_type( $json_ld['@type'] ) ) {
			return $this->augment_product_node( $json_ld, $product );
		}

		return $json_ld;
	}

	/**
	 * Augment a single Product node.
	 */
	private function augment_product_node( array $node, \WC_Product $product ): array {
		$additions = ProductSchemaBuilder::build( $product, $node );

		$offer_additions = $additions['_offer_additions'] ?? [];
		unset( $additions['_offer_additions'] );

		foreach ( $additions as $key => $value ) {
			if ( ! isset( $node[ $key ] ) || ( is_string( $node[ $key ] ) && empty( $node[ $key ] ) ) ) {
				$node[ $key ] = $value;
			}
		}

		// Augment offer if present.
		if ( ! empty( $offer_additions ) && isset( $node['offers'] ) ) {
			if ( isset( $node['offers']['@type'] ) ) {
				// Single offer.
				$node['offers'] = array_merge( $node['offers'], $offer_additions );
			} elseif ( is_array( $node['offers'] ) ) {
				// Array of offers.
				foreach ( $node['offers'] as &$offer ) {
					if ( is_array( $offer ) ) {
						$offer = array_merge( $offer, $offer_additions );
					}
				}
			}
		}

		return $node;
	}

	/**
	 * Check if a @type value represents a Product.
	 *
	 * @param mixed $type The @type value (string or array).
	 */
	private function is_product_type( $type ): bool {
		if ( is_string( $type ) ) {
			return false !== stripos( $type, 'Product' );
		}

		if ( is_array( $type ) ) {
			foreach ( $type as $t ) {
				if ( false !== stripos( (string) $t, 'Product' ) ) {
					return true;
				}
			}
		}

		return false;
	}
}
