<?php
/**
 * Generates llms.txt content from store data.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\LlmsTxt;

defined( 'ABSPATH' ) || exit;

class LlmsTxtGenerator {

	/**
	 * Generate the llms.txt content.
	 *
	 * @return string The llms.txt content.
	 */
	public static function generate(): string {
		$lines = [];

		// Title.
		$name = get_bloginfo( 'name' );
		$lines[] = "# {$name}";
		$lines[] = '';

		// Description.
		$desc = get_option( 'blazeaid_llms_txt_description', '' );
		if ( empty( $desc ) ) {
			$desc = get_bloginfo( 'description' );
		}
		if ( ! empty( $desc ) ) {
			$lines[] = "> {$desc}";
			$lines[] = '';
		}

		// Store URL.
		$lines[] = '## Store Information';
		$lines[] = '';
		$lines[] = "- Website: " . home_url( '/' );

		$shop_page = wc_get_page_permalink( 'shop' );
		if ( $shop_page ) {
			$lines[] = "- Shop: {$shop_page}";
		}

		$lines[] = '';

		// Product categories.
		$categories = get_terms( [
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => 20,
		] );

		if ( ! is_wp_error( $categories ) && ! empty( $categories ) ) {
			$lines[] = '## Product Categories';
			$lines[] = '';
			foreach ( $categories as $cat ) {
				if ( 'uncategorized' === $cat->slug ) {
					continue;
				}
				$url     = get_term_link( $cat );
				$lines[] = "- [{$cat->name}]({$url}): {$cat->count} products";
			}
			$lines[] = '';
		}

		// Key pages.
		$lines[] = '## Key Pages';
		$lines[] = '';

		$key_pages = self::get_key_pages();
		foreach ( $key_pages as $label => $url ) {
			$lines[] = "- [{$label}]({$url})";
		}
		$lines[] = '';

		// Product count.
		$product_count = (int) wp_count_posts( 'product' )->publish;
		$lines[] = '## Catalog';
		$lines[] = '';
		$lines[] = "- Total products: {$product_count}";

		// Currency.
		$currency = get_woocommerce_currency();
		$lines[]  = "- Currency: {$currency}";

		// Sitemap.
		$sitemap = home_url( '/sitemap.xml' );
		$lines[] = '';
		$lines[] = "## Sitemap";
		$lines[] = '';
		$lines[] = "- [{$sitemap}]({$sitemap})";

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Get key store pages.
	 *
	 * @return array<string, string> Label => URL.
	 */
	private static function get_key_pages(): array {
		$pages = [];

		// WooCommerce pages.
		$wc_pages = [
			'shop'      => __( 'Shop', 'blaze-ai-discovery-for-woocommerce' ),
			'cart'      => __( 'Cart', 'blaze-ai-discovery-for-woocommerce' ),
			'checkout'  => __( 'Checkout', 'blaze-ai-discovery-for-woocommerce' ),
			'myaccount' => __( 'My Account', 'blaze-ai-discovery-for-woocommerce' ),
		];

		foreach ( $wc_pages as $slug => $label ) {
			$url = wc_get_page_permalink( $slug );
			if ( $url ) {
				$pages[ $label ] = $url;
			}
		}

		// Common pages by slug.
		$common_slugs = [ 'about', 'about-us', 'contact', 'contact-us', 'faq', 'returns', 'refund-policy', 'shipping', 'privacy-policy', 'terms-and-conditions' ];

		foreach ( $common_slugs as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page && 'publish' === $page->post_status ) {
				$pages[ $page->post_title ] = get_permalink( $page->ID );
			}
		}

		// Privacy policy page (WordPress setting).
		$privacy_id = (int) get_option( 'wp_page_for_privacy_policy' );
		if ( $privacy_id && 'publish' === get_post_status( $privacy_id ) ) {
			$pages[ get_the_title( $privacy_id ) ] = get_permalink( $privacy_id );
		}

		return $pages;
	}

	/**
	 * Generate and cache the content.
	 */
	public static function get_cached(): string {
		$content = get_option( 'blazeaid_llms_txt_content', '' );

		if ( empty( $content ) ) {
			$content = self::generate();
			update_option( 'blazeaid_llms_txt_content', $content, false );
		}

		return $content;
	}

	/**
	 * Invalidate the cache (call on relevant changes).
	 */
	public static function invalidate(): void {
		delete_option( 'blazeaid_llms_txt_content' );
	}
}
