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

		if ( self::is_probe_request() ) {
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

		$hash = VisitorIdentifier::hash();
		$caps = apply_filters( 'blazeaid_daily_write_caps', [ 'visits' => 5000, 'endpoint_log' => 2000, 'llms_txt' => 1000 ] );
		// Throttle first: a repeat from the same crawler must not consume the daily cap.
		if ( ! WriteGuard::allow( 'bot:' . $hash . ':' . $platform, MINUTE_IN_SECONDS ) || ! WriteGuard::under_daily_cap( 'endpoint_log', (int) $caps['endpoint_log'] ) ) {
			return;
		}

		global $wpdb;

		$wpdb->insert(
			\BlazeAiDiscovery\Database\Tables::endpoint_log(),
			[
				'requested_at'     => current_time( 'mysql', true ),
				'endpoint'         => 'page_crawl',
				'agent_identifier' => $platform,
				'ip_hash'          => $hash,
				'user_agent'       => mb_substr( $ua, 0, 512 ),
				'query_params'     => wp_json_encode( [
					'url'        => esc_url_raw( home_url( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/' ) ),
					'product_id' => function_exists( 'is_product' ) && is_product() ? get_the_ID() : null,
				] ),
			],
			[ '%s', '%s', '%s', '%s', '%s', '%s' ]
		);
	}

	/**
	 * The crawler-access probe service marks its own crawler-UA and control
	 * fetches with `X-Blazeaid-Probe` (spec §2.3, 2026-08-28 amendment).
	 * Those requests must never reach the endpoint log, or the plugin's own
	 * probes would count as origin sightings (Verdict rule 2). Spoofing the
	 * header only suppresses logging of the spoofer's own hits.
	 */
	private static function is_probe_request(): bool {
		if ( ! isset( $_SERVER['HTTP_X_BLAZEAID_PROBE'] ) ) {
			return false;
		}

		return '' !== trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_BLAZEAID_PROBE'] ) ) );
	}
}
