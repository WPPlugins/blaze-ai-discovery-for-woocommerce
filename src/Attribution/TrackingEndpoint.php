<?php
/**
 * REST endpoint: POST /wp-json/blazeaid/v1/track
 *
 * Public endpoint (no auth) protected by payload signature validation.
 * Receives AI referral data from the inline JS tracker and stores it.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class TrackingEndpoint {

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );

		// Bypass ALTCHA CAPTCHA for our tracking endpoint.
		// ALTCHA runs at init:1 and blocks POST requests without a CAPTCHA token.
		// Our tracking endpoint is a public beacon from anonymous visitors where
		// CAPTCHA is impossible. Our payload signature provides CSRF protection.
		// We must hook before ALTCHA (init:0) to modify its settings.
		add_action( 'plugins_loaded', [ $this, 'register_altcha_bypass' ], 1 );
	}

	/**
	 * Register the ALTCHA bypass by modifying its settings to exclude our endpoint.
	 */
	public function register_altcha_bypass(): void {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		if ( false === strpos( $uri, 'blazeaid/v1/track' ) ) {
			return;
		}

		// Remove ALTCHA's interceptor entirely for this request.
		// It hooks at init:1, so we remove it before it fires.
		add_action( 'init', static function () {
			remove_action( 'init', 'altcha_interceptor', 1 );
		}, 0 );
	}

	public function register_routes(): void {
		register_rest_route(
			'blazeaid/v1',
			'/track',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_track' ],
				'permission_callback' => '__return_true', // Public — anonymous visitors.
			]
		);
	}

	/**
	 * Handle an incoming tracking request.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response
	 */
	public function handle_track( \WP_REST_Request $request ): \WP_REST_Response {
		$body = $request->get_json_params();

		// Validate required fields.
		$payload   = $body['payload'] ?? null;
		$signature = $body['signature'] ?? null;

		if ( ! is_array( $payload ) || ! is_string( $signature ) ) {
			return new \WP_REST_Response( [ 'success' => false ], 200 );
		}

		// Validate signature (silently reject — don't reveal failure reason).
		if ( ! PayloadSignature::validate( $signature, $payload ) ) {
			return new \WP_REST_Response( [ 'success' => false ], 200 );
		}

		$platform         = sanitize_text_field( $body['platform'] ?? '' );
		$detection_method = sanitize_text_field( $body['detection_method'] ?? '' );

		if ( empty( $platform ) || empty( $detection_method ) ) {
			return new \WP_REST_Response( [ 'success' => false ], 200 );
		}

		$allowed_platforms = array_keys( Platforms::referrer_patterns() + [ 'google_ai' => [], 'other_ai' => [] ] );
		if ( ! in_array( $platform, $allowed_platforms, true ) ) {
			$platform = 'other_ai';
		}

		$allowed_methods = [ 'referrer', 'utm', 'text_fragment' ];
		if ( ! in_array( $detection_method, $allowed_methods, true ) ) {
			return new \WP_REST_Response( [ 'success' => false ], 200 );
		}

		global $wpdb;

		$table = \BlazeAiDiscovery\Database\Tables::visits();

		$inserted = $wpdb->insert(
			$table,
			[
				'visited_at'       => current_time( 'mysql', true ),
				'platform'         => $platform,
				'detection_method' => $detection_method,
				'referrer_url'     => $this->sanitize_url( $body['referrer_url'] ?? null ),
				'landing_url'      => $this->sanitize_url( $payload['url'] ?? '' ),
				'product_id'       => absint( $payload['product_id'] ?? 0 ) ?: null,
				'visitor_hash'     => VisitorIdentifier::hash(),
				'utm_source'       => $this->sanitize_short( $body['utm_source'] ?? null ),
				'utm_medium'       => $this->sanitize_short( $body['utm_medium'] ?? null ),
				'utm_campaign'     => $this->sanitize_short( $body['utm_campaign'] ?? null ),
				'search_query'     => $this->sanitize_short( $body['search_query'] ?? null ),
			],
			[ '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' ]
		);

		if ( false === $inserted ) {
			return new \WP_REST_Response( [ 'success' => false ], 200 );
		}

		return new \WP_REST_Response(
			[
				'success'  => true,
				'visit_id' => $wpdb->insert_id,
			],
			200
		);
	}

	private function sanitize_url( ?string $url ): ?string {
		if ( null === $url || '' === $url ) {
			return null;
		}
		$url = esc_url_raw( $url );
		return mb_substr( $url, 0, 2048 ) ?: null;
	}

	private function sanitize_short( ?string $value ): ?string {
		if ( null === $value || '' === $value ) {
			return null;
		}
		return mb_substr( sanitize_text_field( $value ), 0, 255 ) ?: null;
	}
}
