<?php
/**
 * Site speed check via Blaze Commerce PageSpeed proxy.
 *
 * Sends the store's public URL to pagespeed.blz.au which calls
 * Google PageSpeed Insights with our API key and returns Lighthouse
 * performance scores. Falls back to server-side timing if unavailable.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

class SiteSpeed implements CheckInterface {

	private const PROXY_URL = 'https://pagespeed.blz.au/webhook/ps';

	public function name(): string {
		return __( 'Site Speed (PageSpeed Insights)', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		if ( ! \BlazeAiDiscovery\Cloud\Consent::granted() ) {
			return [
				'status'  => 'info',
				'message' => __( 'Cloud checks are off. Enable them to measure PageSpeed Insights performance (sends your store URL to Blaze Commerce).', 'blaze-ai-discovery-for-woocommerce' ),
				'link'    => [
					'url'   => admin_url( 'admin.php?page=blazeaid-audit' ),
					'label' => __( 'Enable cloud checks', 'blaze-ai-discovery-for-woocommerce' ),
				],
			];
		}

		$site_url = home_url( '/' );

		$api_url = add_query_arg(
			[
				'url'      => $site_url,
				'strategy' => 'mobile',
			],
			self::PROXY_URL
		);

		$response = wp_remote_get( $api_url, [
			'timeout' => 90,
		] );

		if ( is_wp_error( $response ) ) {
			return self::fallback_check( $response->get_error_message() );
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return self::fallback_check(
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'PageSpeed service returned status %d.', 'blaze-ai-discovery-for-woocommerce' ),
					$code
				)
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || ! isset( $body['score'] ) ) {
			return self::fallback_check( __( 'Unexpected response from PageSpeed service.', 'blaze-ai-discovery-for-woocommerce' ) );
		}

		$score = (int) $body['score'];

		// Build metrics string from returned data.
		$metrics = [];
		if ( ! empty( $body['fcp'] ) ) {
			$metrics[] = 'FCP: ' . $body['fcp'];
		}
		if ( ! empty( $body['lcp'] ) ) {
			$metrics[] = 'LCP: ' . $body['lcp'];
		}
		if ( isset( $body['cls'] ) ) {
			$metrics[] = 'CLS: ' . $body['cls'];
		}
		if ( ! empty( $body['tbt'] ) ) {
			$metrics[] = 'TBT: ' . $body['tbt'];
		}
		if ( ! empty( $body['si'] ) ) {
			$metrics[] = 'SI: ' . $body['si'];
		}

		$metrics_str = ! empty( $metrics ) ? ' (' . implode( ', ', $metrics ) . ')' : '';

		$report_link = [
			'url'   => 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( $site_url ),
			'label' => __( 'View full report', 'blaze-ai-discovery-for-woocommerce' ),
		];

		if ( $score >= 90 ) {
			return [
				'status'  => 'pass',
				'message' => sprintf(
					/* translators: 1: score, 2: metrics string */
					__( 'PageSpeed score: %1$d/100 — excellent.%2$s', 'blaze-ai-discovery-for-woocommerce' ),
					$score,
					$metrics_str
				),
				'link'    => $report_link,
			];
		}

		if ( $score >= 50 ) {
			return [
				'status'  => 'warning',
				'message' => sprintf(
					/* translators: 1: score, 2: metrics string */
					__( 'PageSpeed score: %1$d/100 — needs improvement. Slow sites may cause AI agents to time out.%2$s', 'blaze-ai-discovery-for-woocommerce' ),
					$score,
					$metrics_str
				),
				'link'    => $report_link,
			];
		}

		return [
			'status'  => 'fail',
			'message' => sprintf(
				/* translators: 1: score, 2: metrics string */
				__( 'PageSpeed score: %1$d/100 — poor. AI agents will likely time out on slow pages. Optimise your site performance.%2$s', 'blaze-ai-discovery-for-woocommerce' ),
				$score,
				$metrics_str
			),
			'link'    => $report_link,
		];
	}

	/**
	 * Fallback if proxy is unavailable — use server-to-server timing.
	 *
	 * @param string $reason Why the proxy call failed.
	 */
	private static function fallback_check( string $reason ): array {
		$start    = microtime( true );
		$response = wp_remote_get( home_url( '/' ), [
			'timeout' => 15,
		] );
		$elapsed  = microtime( true ) - $start;

		if ( is_wp_error( $response ) ) {
			return [
				'status'  => 'warning',
				'message' => sprintf(
					/* translators: %s: error reason */
					__( 'Could not measure site speed (%s). AI agents may time out on slow responses.', 'blaze-ai-discovery-for-woocommerce' ),
					$reason
				),
			];
		}

		$ms = round( $elapsed * 1000 );

		return [
			'status'  => $ms < 3000 ? 'pass' : 'warning',
			'message' => sprintf(
				/* translators: 1: milliseconds, 2: fallback reason */
				__( 'Server response: %1$dms (fallback — PageSpeed service unavailable: %2$s).', 'blaze-ai-discovery-for-woocommerce' ),
				$ms,
				$reason
			),
		];
	}
}
