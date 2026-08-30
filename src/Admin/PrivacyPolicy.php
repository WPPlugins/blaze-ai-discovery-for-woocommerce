<?php
/**
 * Suggested privacy-policy text (Settings > Privacy > Policy Guide).
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Admin;

defined( 'ABSPATH' ) || exit;

class PrivacyPolicy {

	public function register(): void {
		add_action( 'admin_init', [ $this, 'add_content' ] );
	}

	public function add_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p>' . esc_html__( 'Blaze AI Discovery records visits that arrive from AI assistants (the referring AI platform, the landing page URL, UTM parameters and a salted, irreversible hash of the visitor IP and browser). It also records requests from known AI crawlers, including their user-agent string. This data is stored in this site\'s own database and deleted after 90 days. It sets three first-party cookies (blazeaid_src, blazeaid_ts, blazeaid_lp) for 30 days only when an AI referral is detected, to attribute later orders. If cloud checks are enabled by the site owner, the site\'s public URL is sent to Blaze Commerce to run Core Web Vitals (Google Chrome UX Report) checks, the site\'s public URL and one public product URL are sent for the crawler-access check, and once a month, or when a site administrator requests a refresh, the site\'s domain, store country, locale and up to five product category names are sent to Blaze Commerce to retrieve an AI visibility report compiled from DataForSEO data; no customer or order data is ever sent.', 'blaze-ai-discovery-for-woocommerce' ) . '</p>';
		wp_add_privacy_policy_content( 'Blaze AI Discovery for WooCommerce', wp_kses_post( $content ) );
	}
}
