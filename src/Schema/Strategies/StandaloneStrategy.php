<?php
/**
 * Standalone JSON-LD output when no other schema plugin is active.
 *
 * Outputs a complete Product @graph block in wp_footer.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Schema\Strategies;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Schema\Builders\ProductSchemaBuilder;

// Unreachable in production: WooCommerce is a hard requirement (Requires
// Plugins in the plugin header), so WC_Structured_Data always exists and
// CompatibilityDetector never returns STANDALONE on a real store. Kept only
// so the detector's STANDALONE branch has a strategy to instantiate.
class StandaloneStrategy implements StrategyInterface {

	public function register(): void {
		add_action( 'wp_footer', [ $this, 'output_schema' ], 10 );
	}

	/**
	 * Output complete Product JSON-LD on product pages.
	 */
	public function output_schema(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		$product = wc_get_product( get_the_ID() );
		if ( ! $product ) {
			return;
		}

		$schema = $this->build_full_schema( $product );

		// Default flags escape "/" as "\/", so a "</script>" inside any value
		// cannot terminate the script element. Unicode escaping is harmless for JSON-LD.
		$json = wp_json_encode( $schema );
		if ( false === $json ) {
			return;
		}
		echo '<script type="application/ld+json">' . $json . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD produced by wp_json_encode() with default (slash-escaping) flags; HTML escaping would corrupt it.
	}

	/**
	 * Build a complete Product schema from scratch.
	 */
	private function build_full_schema( \WC_Product $product ): array {
		$url        = get_permalink( $product->get_id() );
		$product_id = $product->get_id();
		$additions  = ProductSchemaBuilder::build( $product );

		$offer_additions = $additions['_offer_additions'] ?? [];
		unset( $additions['_offer_additions'] );

		// Build base Product.
		$data = [
			'@context'    => 'https://schema.org',
			'@type'       => 'Product',
			'@id'         => $url . '#product',
			'name'        => $product->get_name(),
			'url'         => $url,
			'description' => wp_strip_all_tags( $product->get_short_description() ?: $product->get_description() ),
		];

		// Featured image.
		$image_id = $product->get_image_id();
		if ( $image_id ) {
			$data['image'] = wp_get_attachment_url( $image_id );
		}

		// Merge additions.
		$data = array_merge( $data, $additions );

		// Build Offer.
		$price = $product->get_price();
		if ( '' !== $price && null !== $price ) {
			$offer = array_merge(
				[
					'@type'         => 'Offer',
					'url'           => $url,
					'price'         => $price,
					'priceCurrency' => get_woocommerce_currency(),
					'availability'  => $product->is_in_stock()
						? 'https://schema.org/InStock'
						: 'https://schema.org/OutOfStock',
				],
				$offer_additions
			);

			$data['offers'] = $offer;
		}

		// Reviews.
		$review_count = (int) $product->get_review_count();
		$avg_rating   = (float) $product->get_average_rating();
		if ( $review_count > 0 && $avg_rating > 0 ) {
			$data['aggregateRating'] = [
				'@type'       => 'AggregateRating',
				'ratingValue' => $avg_rating,
				'reviewCount' => $review_count,
			];
		}

		return $data;
	}
}
