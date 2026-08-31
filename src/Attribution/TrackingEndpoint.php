<?php
/**
 * REST endpoint: POST /wp-json/blazeaid/v1/track
 *
 * Public endpoint (no auth) protected by payload signature validation.
 * Receives AI referral data from the inline JS tracker and stores it; the
 * platform is derived server-side from the referrer host and utm_source.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class TrackingEndpoint {

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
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
	 * The platform is derived here from the referrer host and utm_source —
	 * never trusted from the body. A well-formed but expired signature (a
	 * page cached longer than the window) is answered with a fresh one so
	 * the tracker can retry once.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response
	 */
	public function handle_track( \WP_REST_Request $request ): \WP_REST_Response {
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : [];

		// Validate required fields.
		$payload   = $body['payload'] ?? null;
		$signature = $body['signature'] ?? null;

		if ( ! is_array( $payload ) || ! is_string( $signature ) ) {
			return new \WP_REST_Response( [ 'success' => false ], 200 );
		}

		// Validate signature (silently reject — don't reveal failure reason).
		if ( ! PayloadSignature::validate( $signature, $payload ) ) {
			$fresh = PayloadSignature::resign_if_stale( $signature, $payload );
			if ( null !== $fresh ) {
				return new \WP_REST_Response( [ 'success' => false, 'resign' => $fresh ], 200 );
			}
			return new \WP_REST_Response( [ 'success' => false ], 200 );
		}

		$detected = self::detect( $body );
		if ( null === $detected ) {
			return new \WP_REST_Response( [ 'success' => false ], 200 );
		}
		[ $platform, $detection_method ] = $detected;

		$landing = is_string( $payload['url'] ?? null ) ? $payload['url'] : '';
		$hash    = VisitorIdentifier::hash();
		$caps    = apply_filters( 'blazeaid_daily_write_caps', [ 'visits' => 5000, 'endpoint_log' => 2000, 'llms_txt' => 1000 ] );
		// Throttle first: a repeat from the same visitor must not consume the daily cap.
		if ( ! WriteGuard::allow( 'visit:' . $hash . ':' . md5( $landing ), 10 * MINUTE_IN_SECONDS ) || ! WriteGuard::under_daily_cap( 'visits', (int) $caps['visits'] ) ) {
			return new \WP_REST_Response( [ 'success' => true ], 200 ); // Accepted, deliberately not stored.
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
				'visitor_hash'     => $hash,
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

		return new \WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * Derive platform and detection method server-side, in the same order
	 * the tracker does: referrer host, then utm_source, then the text
	 * fragment (which never reaches the server, so the client's
	 * detection_method is accepted as a hint for that layer only and the
	 * platform is fixed to google_ai). The client's platform field is
	 * ignored.
	 *
	 * @param array $body Decoded request body.
	 * @return array{0: string, 1: string}|null [ platform, method ] or null when nothing is detected.
	 */
	public static function detect( array $body ): ?array {
		$referrer = is_string( $body['referrer_url'] ?? null ) ? $body['referrer_url'] : '';
		if ( '' !== $referrer ) {
			$platform = Platforms::platform_from_referrer( $referrer );
			if ( null !== $platform ) {
				return [ $platform, 'referrer' ];
			}
		}

		$utm_source = is_string( $body['utm_source'] ?? null ) ? $body['utm_source'] : '';
		if ( '' !== $utm_source ) {
			$platform = Platforms::platform_from_utm_source( $utm_source );
			if ( null !== $platform ) {
				return [ $platform, 'utm' ];
			}
		}

		$hint = is_string( $body['detection_method'] ?? null ) ? $body['detection_method'] : '';
		if ( 'text_fragment' === $hint ) {
			return [ 'google_ai', 'text_fragment' ];
		}

		return null;
	}

	/**
	 * @param mixed $url Raw request value; must be typed-checked since callers
	 *                   send arbitrary JSON (arrays would otherwise crash esc_url_raw()).
	 */
	private function sanitize_url( $url ): ?string {
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}
		$url = esc_url_raw( $url );
		return mb_substr( $url, 0, 2048 ) ?: null;
	}

	/**
	 * @param mixed $value Raw request value; must be type-checked since callers
	 *                     send arbitrary JSON (arrays would otherwise crash sanitize_text_field()).
	 */
	private function sanitize_short( $value ): ?string {
		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}
		return mb_substr( sanitize_text_field( $value ), 0, 255 ) ?: null;
	}
}
