<?php
/**
 * HTTP client for api.blazecommerce.io — consent-gated, site-verified.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Cloud;

defined( 'ABSPATH' ) || exit;

class CloudClient {

	public const BASE_URL = 'https://api.blazecommerce.io/v1/';

	/**
	 * POST a request to the Blaze Commerce cloud API.
	 *
	 * Adds `site`, `site_token` and `plugin` fields to $body, refuses to run
	 * unless cloud consent has been granted, and maps known error responses
	 * to typed WP_Error codes.
	 *
	 * @param string $endpoint Endpoint path relative to the base URL, e.g. "crawler-access".
	 * @param array  $body     Request body fields (merged with site/site_token/plugin).
	 * @return array|\WP_Error Decoded JSON response on success.
	 */
	public static function post( string $endpoint, array $body ) {
		if ( ! Consent::granted() ) {
			return new \WP_Error(
				'consent_required',
				__( 'Cloud checks are not enabled for this site.', 'blaze-ai-discovery-for-woocommerce' )
			);
		}

		$base_url = apply_filters( 'blazeaid_cloud_base_url', self::BASE_URL );

		$payload = array_merge(
			$body,
			[
				'site'       => home_url( '/' ),
				'site_token' => SiteToken::get(),
				'plugin'     => [
					'version' => defined( 'BLAZEAID_VERSION' ) ? BLAZEAID_VERSION : '',
					'wp'      => get_bloginfo( 'version' ),
					'wc'      => defined( 'WC_VERSION' ) ? WC_VERSION : null,
					'php'     => PHP_VERSION,
				],
			]
		);

		$url = rtrim( $base_url, '/' ) . '/' . ltrim( $endpoint, '/' );

		$response = wp_remote_post(
			$url,
			[
				'timeout' => 25,
				'headers' => [
					'Content-Type' => 'application/json',
					'User-Agent'   => 'BlazeAiDiscovery/' . ( defined( 'BLAZEAID_VERSION' ) ? BLAZEAID_VERSION : '0.0.0' ),
				],
				'body'    => wp_json_encode( $payload ),
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 200 && $code < 300 ) {
			return is_array( $data ) ? $data : [];
		}

		$error_codes = [
			403 => 'site_verification_failed',
			429 => 'rate_limited',
			503 => 'disabled',
		];
		$error_code = $error_codes[ $code ] ?? 'http_error';

		$message = ( is_array( $data ) && isset( $data['message'] ) && is_string( $data['message'] ) )
			? $data['message']
			: __( 'Blaze Commerce cloud request failed.', 'blaze-ai-discovery-for-woocommerce' );

		$notices = ( is_array( $data ) && isset( $data['notices'] ) && is_array( $data['notices'] ) )
			? $data['notices']
			: [];

		return new \WP_Error(
			$error_code,
			$message,
			[
				'status'  => $code,
				'notices' => $notices,
			]
		);
	}
}
