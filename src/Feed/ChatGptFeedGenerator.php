<?php
/**
 * Generates a product feed compatible with OpenAI's ChatGPT merchant spec.
 *
 * Required fields: title, description, price, currency, availability,
 * image_url, product_url, brand, category.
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
		$price = $product->get_price();
		if ( '' === $price || null === $price ) {
			return null;
		}

		$image_id  = $product->get_image_id() ?: ( $parent ? $parent->get_image_id() : 0 );
		$image_url = $image_id ? wp_get_attachment_url( $image_id ) : '';

		if ( empty( $image_url ) ) {
			return null;
		}

		$source   = $parent ?: $product;
		$desc     = wp_strip_all_tags( $source->get_short_description() ?: $source->get_description() );
		$brand    = BrandPresence::detect_brand( $source );
		$cats     = wp_get_object_terms( $source->get_id(), 'product_cat', [ 'fields' => 'names' ] );
		$category = ( ! is_wp_error( $cats ) && ! empty( $cats ) ) ? $cats[0] : '';

		return [
			'id'           => (string) $product->get_id(),
			'title'        => $product->get_name(),
			'description'  => mb_substr( $desc, 0, 5000 ),
			'price'        => (float) $price,
			'currency'     => get_woocommerce_currency(),
			'availability' => $product->is_in_stock() ? 'in_stock' : 'out_of_stock',
			'image_url'    => $image_url,
			'product_url'  => get_permalink( $source->get_id() ),
			'brand'        => $brand,
			'category'     => $category,
			'sku'          => $product->get_sku(),
			'condition'    => 'new',
		];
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
	 * Get the feed download URL.
	 */
	public static function get_feed_url(): string {
		$upload_dir = wp_upload_dir();
		return $upload_dir['baseurl'] . '/blazeaid/chatgpt-product-feed.json';
	}
}
