<?php
/**
 * Generates a product feed compatible with OpenAI's ChatGPT merchant spec.
 *
 * Required fields per the OpenAI product feed spec: item_id, title,
 * description, url, image_url, price, availability, brand,
 * target_countries, is_eligible_search, is_eligible_checkout.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Feed;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Scoring\Criteria\BrandPresence;

class ChatGptFeedGenerator {

	/**
	 * Generate the feed as an array of product objects.
	 *
	 * @return array[] Array of product feed entries.
	 */
	public static function generate(): array {
		$products = wc_get_products( [
			'status' => 'publish',
			'limit'  => -1,
			'return' => 'objects',
			'type'   => [ 'simple', 'external' ],
		] );

		// Also get the default variation of variable products.
		$variable = wc_get_products( [
			'status' => 'publish',
			'limit'  => -1,
			'return' => 'objects',
			'type'   => [ 'variable' ],
		] );

		$feed = [];

		foreach ( $products as $product ) {
			$entry = self::build_entry( $product );
			if ( $entry ) {
				$feed[] = $entry;
			}
		}

		foreach ( $variable as $product ) {
			$children = $product->get_children();
			if ( empty( $children ) ) {
				continue;
			}
			// Include each visible variation.
			foreach ( $children as $var_id ) {
				$variation = wc_get_product( $var_id );
				if ( $variation && $variation->is_purchasable() && 'publish' === $variation->get_status() ) {
					$entry = self::build_entry( $variation, $product );
					if ( $entry ) {
						$feed[] = $entry;
					}
				}
			}
		}

		return $feed;
	}

	/**
	 * Build a single feed entry.
	 *
	 * @param \WC_Product      $product The product or variation.
	 * @param \WC_Product|null $parent  Parent product for variations.
	 * @return array|null Feed entry or null if invalid.
	 */
	private static function build_entry( \WC_Product $product, ?\WC_Product $parent = null ): ?array {
		$source = $parent ?: $product;
		if ( 'hidden' === $source->get_catalog_visibility() || '' !== (string) get_post_field( 'post_password', $source->get_id() ) ) {
			return null;
		}

		$price = $product->get_price();
		if ( '' === $price || null === $price ) {
			return null;
		}

		$image_id  = $product->get_image_id() ?: ( $parent ? $parent->get_image_id() : 0 );
		$image_url = $image_id ? wp_get_attachment_url( $image_id ) : '';

		if ( empty( $image_url ) ) {
			return null;
		}

		$desc  = wp_strip_all_tags( $source->get_short_description() ?: $source->get_description() );
		$brand = BrandPresence::detect_brand( $source );

		if ( '' === trim( (string) $brand ) ) {
			/**
			 * Filter the brand used when a product has none. Defaults to the site name,
			 * since single-brand stores are their own brand.
			 *
			 * @param string      $brand   Fallback brand.
			 * @param \WC_Product $product The product.
			 */
			$brand = apply_filters( 'blazeaid_feed_default_brand', get_bloginfo( 'name' ), $product );
		}

		$cats = wp_get_object_terms( $source->get_id(), 'product_cat', [ 'fields' => 'names' ] );

		$is_variation = null !== $parent;
		$gtin         = method_exists( $product, 'get_global_unique_id' ) ? (string) $product->get_global_unique_id() : '';
		$categories   = ( ! is_wp_error( $cats ) && ! empty( $cats ) ) ? implode( ' > ', array_map( [ FeedFormatter::class, 'text' ], $cats ) ) : '';

		$variant_dict = '';
		if ( $is_variation && method_exists( $product, 'get_attributes' ) ) {
			$attrs = [];
			foreach ( $product->get_attributes() as $name => $value ) {
				if ( '' !== (string) $value ) {
					$label           = FeedFormatter::text( wc_attribute_label( str_replace( 'attribute_', '', $name ) ) );
					$attrs[ $label ] = FeedFormatter::text( (string) $value );
				}
			}
			$variant_dict = ! empty( $attrs ) ? wp_json_encode( $attrs ) : '';
		}

		$entry = [
			'item_id'                => (string) $product->get_id(),
			'title'                  => mb_substr( FeedFormatter::text( $product->get_name() ), 0, 150 ),
			'description'            => mb_substr( FeedFormatter::text( $desc ), 0, 5000 ),
			'url'                    => get_permalink( $source->get_id() ),
			'image_url'              => $image_url,
			'price'                  => FeedFormatter::price( (float) $price, get_woocommerce_currency() ),
			'availability'           => self::availability( $product ),
			'brand'                  => mb_substr( FeedFormatter::text( (string) $brand ), 0, 70 ),
			'product_category'       => $categories,
			'gtin'                   => preg_replace( '/\D/', '', $gtin ),
			'mpn'                    => mb_substr( (string) $product->get_sku(), 0, 70 ),
			'condition'              => 'new',
			'is_eligible_search'     => FeedFormatter::bool( true ),
			'is_eligible_checkout'   => FeedFormatter::bool( false ),
			'target_countries'       => implode( ',', TargetCountries::list() ),
			'store_country'          => TargetCountries::base_country(),
			'group_id'               => $is_variation ? (string) $parent->get_id() : '',
			'listing_has_variations' => FeedFormatter::bool( $is_variation ),
			'variant_dict'           => $variant_dict,
			'is_digital'             => FeedFormatter::bool( $product->is_virtual() || $product->is_downloadable() ),
		];

		/**
		 * Filter a single feed entry before output.
		 *
		 * @param array       $entry   Entry keyed by FeedFormatter::COLUMNS.
		 * @param \WC_Product $product Product or variation.
		 */
		return apply_filters( 'blazeaid_feed_entry', $entry, $product );
	}

	/**
	 * Determine the OpenAI availability value for a product.
	 *
	 * @param \WC_Product $product The product or variation.
	 */
	private static function availability( \WC_Product $product ): string {
		// Backorder-enabled products are purchasable; the spec requires an
		// availability_date for 'backorder', which arrives with 1.2.
		return $product->is_in_stock() ? 'in_stock' : 'out_of_stock';
	}

	/**
	 * Generate and save the feed to a file.
	 *
	 * @return string|false File path on success, false on failure.
	 */
	public static function generate_file(): string {
		$feed = self::generate();

		$upload_dir = wp_upload_dir();
		$dir        = $upload_dir['basedir'] . '/blazeaid';

		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		// Initialize WP Filesystem.
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();

		// Write JSON feed.
		$json_path = $dir . '/chatgpt-product-feed.json';
		$written   = $wp_filesystem->put_contents(
			$json_path,
			wp_json_encode( $feed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
			FS_CHMOD_FILE
		);

		if ( ! $written ) {
			return '';
		}

		// Write CSV feed (the format OpenAI ingests).
		$csv_path     = $dir . '/chatgpt-product-feed.csv';
		$csv_written  = $wp_filesystem->put_contents( $csv_path, FeedFormatter::to_csv( $feed ), FS_CHMOD_FILE );
		if ( ! $csv_written ) {
			return '';
		}

		// Protect directory.
		$htaccess = $dir . '/.htaccess';
		if ( ! $wp_filesystem->exists( $htaccess ) ) {
			$wp_filesystem->put_contents( $htaccess, "Options -Indexes\n", FS_CHMOD_FILE );
		}

		// Store metadata.
		update_option( 'blazeaid_feed_generated_at', current_time( 'mysql', true ) );
		update_option( 'blazeaid_feed_product_count', count( $feed ) );

		return $json_path;
	}

	/**
	 * Public URL of the CSV feed (the format OpenAI ingests).
	 */
	public static function get_feed_url(): string {
		$upload_dir = wp_upload_dir();
		return $upload_dir['baseurl'] . '/blazeaid/chatgpt-product-feed.csv';
	}

	/**
	 * Public URL of the JSON feed (human-readable mirror of the CSV).
	 */
	public static function get_json_url(): string {
		$upload_dir = wp_upload_dir();
		return $upload_dir['baseurl'] . '/blazeaid/chatgpt-product-feed.json';
	}
}
