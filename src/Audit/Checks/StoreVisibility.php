<?php
/**
 * "Store visibility" audit row: WooCommerce's Coming soon mode (WC >= 9.1,
 * WooCommerce -> Settings -> Site visibility) serves a placeholder page to
 * every anonymous visitor — AI crawlers included — until the owner clicks
 * "Go live". Every other row can pass while nothing of the store is
 * reachable, so this one fails loudly.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

class StoreVisibility implements CheckInterface {

	/** WooCommerce option: 'yes' while the site is in Coming soon mode. */
	public const OPTION_COMING_SOON = 'woocommerce_coming_soon';

	/** WooCommerce option: 'yes' restricts Coming soon to the store pages only. */
	public const OPTION_STORE_PAGES_ONLY = 'woocommerce_store_pages_only';

	public function name(): string {
		return __( 'Store visibility', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		if ( ! self::coming_soon() ) {
			return [
				'status'  => 'pass',
				'message' => __( 'Your store is live: shop and product pages are served to visitors and AI crawlers.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		$message = self::store_pages_only()
			? __( 'WooCommerce is in "Coming soon" mode for the store pages: the shop, product, cart and checkout pages show a placeholder to every visitor who is not logged in — AI crawlers included — until you go live.', 'blaze-ai-discovery-for-woocommerce' )
			: __( 'WooCommerce is in "Coming soon" mode: the whole site shows a placeholder to every visitor who is not logged in — AI crawlers included — until you go live.', 'blaze-ai-discovery-for-woocommerce' );

		return [
			'status'  => 'fail',
			'message' => $message,
			'link'    => [
				'url'   => admin_url( 'admin.php?page=wc-settings&tab=site-visibility' ),
				'label' => __( 'Go live in WooCommerce → Settings → Site visibility', 'blaze-ai-discovery-for-woocommerce' ),
			],
		];
	}

	/**
	 * Whether WooCommerce is in Coming soon mode. Prefers WooCommerce's own
	 * helper when the running version ships one (its answer wins over the
	 * raw option); otherwise reads the option the feature is stored in.
	 */
	public static function coming_soon(): bool {
		if ( function_exists( 'wc_current_site_visibility' ) ) {
			$visibility = wc_current_site_visibility();
			if ( is_string( $visibility ) && '' !== $visibility ) {
				return 'live' !== strtolower( $visibility );
			}
		}

		return 'yes' === get_option( self::OPTION_COMING_SOON );
	}

	/**
	 * Whether Coming soon covers only the store pages (shop, product, cart,
	 * checkout) rather than the whole site.
	 */
	public static function store_pages_only(): bool {
		return 'yes' === get_option( self::OPTION_STORE_PAGES_ONLY );
	}
}
