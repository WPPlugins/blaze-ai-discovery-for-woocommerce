<?php
/**
 * Server-side AI bot/crawler detection.
 *
 * Catches AI agents (GPTBot, PerplexityBot, ClaudeBot, etc.) that crawl
 * product pages directly. These are logged to the endpoint_log table
 * separately from human visits.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class BotDetector {

	public function register(): void {
		add_action( 'template_redirect', [ $this, 'detect' ] );
	}

	/**
	 * Check if the current request is from a known AI bot and log it.
	 */
	public function detect(): void {
		if ( is_admin() || wp_doing_cron() ) {
			return;
		}

		$ua = isset( $_SERVER['HTTP_USER_AGENT'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
			: '';

		if ( empty( $ua ) ) {
			return;
		}

		$platform = Platforms::classify_bot_ua( $ua );

		if ( null === $platform ) {
			return;
		}

		global $wpdb;

		$wpdb->insert(
			\BlazeAiDiscovery\Database\Tables::endpoint_log(),
			[
				'requested_at'     => current_time( 'mysql', true ),
				'endpoint'         => 'page_crawl',
				'agent_identifier' => $platform,
				'ip_hash'          => VisitorIdentifier::hash(),
				'user_agent'       => mb_substr( $ua, 0, 512 ),
				'query_params'     => wp_json_encode( [
					'url'        => esc_url_raw( home_url( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/' ) ),
					'product_id' => function_exists( 'is_product' ) && is_product() ? get_the_ID() : null,
				] ),
			],
			[ '%s', '%s', '%s', '%s', '%s', '%s' ]
		);
	}
}
