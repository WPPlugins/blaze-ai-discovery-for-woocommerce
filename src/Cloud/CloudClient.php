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

	/** Per-request timeout, seconds, when no deadline is set. */
	public const TIMEOUT = 25;

	/** WP_Error code for a 2xx whose body is not the JSON object the service sends. */
	public const ERROR_BAD_PAYLOAD = 'blazeaid_bad_payload';

	/** WP_Error code for a call skipped or cut short by the request deadline. */
	public const ERROR_BUDGET_EXHAUSTED = 'budget_exhausted';

	/** Top-level key every service response carries. */
	private const REQUIRED_KEYS = [ 'version' ];

	/** Seconds a retry needs on top of the backoff before it is worth attempting. */
	private const RETRY_MIN_REMAINING = 2.0;

	/**
	 * Seconds the cloud calls of this request may take together, armed
	 * into a deadline by the first attempt (see set_budget()), or null.
	 */
	private static ?float $budget = null;

	/** Unix timestamp (float) by which every cloud call must have returned, or null. */
	private static ?float $deadline = null;

	/** Whether a call was skipped or cut short by the deadline since it was set. */
	private static bool $budget_exhausted = false;

	/**
	 * Give the cloud calls of this request a shared budget. The clock
	 * starts at the first call attempted, not here: an inline audit runs
	 * its local checks first (two loopback fetches can take ten seconds on
	 * a slow host) and those must not eat the cloud checks' seconds. Until
	 * a call arms it, remaining() is null and nothing is bounded — so with
	 * consent off (no call is ever attempted) the self-fetch keeps its own
	 * bound only. Null clears budget and deadline.
	 *
	 * @param float|null $seconds Budget in seconds, or null.
	 */
	public static function set_budget( ?float $seconds ): void {
		self::$budget           = null === $seconds ? null : max( 0.0, $seconds );
		self::$deadline         = null;
		self::$budget_exhausted = false;
	}

	/**
	 * Bound every cloud call made from now on: each request's timeout is
	 * cut to what is left before $deadline, a call with under a second left
	 * is not made at all, and either case answers `budget_exhausted` (see
	 * budget_exhausted()). Null lifts the bound (the default: 25 s per call).
	 * Unlike set_budget(), the clock is already running.
	 *
	 * @param float|null $deadline Unix timestamp (microtime(true) scale), or null.
	 */
	public static function set_deadline( ?float $deadline ): void {
		self::$budget           = null;
		self::$deadline         = $deadline;
		self::$budget_exhausted = false;
	}

	/**
	 * Seconds left before the deadline (never below 0), or null without one
	 * (no deadline set, or a budget no call has armed yet).
	 */
	public static function remaining(): ?float {
		if ( null === self::$deadline ) {
			return null;
		}

		return max( 0.0, self::$deadline - microtime( true ) );
	}

	/**
	 * Whether any call since the last set_budget() / set_deadline() /
	 * clear_budget_exhausted() was skipped or cut short by the deadline.
	 * The audit runner reads this after each check to mark rows `pending`.
	 */
	public static function budget_exhausted(): bool {
		return self::$budget_exhausted;
	}

	/**
	 * Reset the exhausted flag without touching the budget or deadline, so
	 * it can be read per check.
	 */
	public static function clear_budget_exhausted(): void {
		self::$budget_exhausted = false;
	}

	/**
	 * Start the budget clock on the first attempt (no-op once armed, or
	 * without a budget).
	 */
	private static function arm(): void {
		if ( null === self::$deadline && null !== self::$budget ) {
			self::$deadline = microtime( true ) + self::$budget;
		}
	}

	/**
	 * POST a request to the Blaze Commerce cloud API.
	 *
	 * Adds `site`, `site_token` and `plugin` fields to $body, refuses to run
	 * unless cloud consent has been granted, and maps known error responses
	 * to typed WP_Error codes.
	 *
	 * A 2xx counts as a success only when the response is JSON
	 * (Content-Type) and decodes to an object carrying `version` plus every
	 * key in $required_keys; anything else (a Cloudflare challenge, an HTML
	 * error page served with 200) is `blazeaid_bad_payload`, so callers
	 * never cache an empty "result".
	 *
	 * Transient failures — a connection error, 429, any 5xx — are retried
	 * once after a short backoff, never past the deadline. A timeout is not
	 * retried: the service is slow, and the retry would only wait again.
	 *
	 * @param string   $endpoint      Endpoint path relative to the base URL, e.g. "crawler-access".
	 * @param array    $body          Request body fields (merged with site/site_token/plugin).
	 * @param string[] $required_keys Top-level keys the decoded response must carry, on top of `version`.
	 * @return array|\WP_Error Decoded JSON response on success.
	 */
	public static function post( string $endpoint, array $body, array $required_keys = [] ) {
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

		$url  = rtrim( $base_url, '/' ) . '/' . ltrim( $endpoint, '/' );
		$json = wp_json_encode( $payload );

		$result = self::attempt( $url, $json, $required_keys );

		if ( self::is_transient( $result ) && self::can_retry() ) {
			$delay = self::retry_delay();
			if ( $delay > 0 ) {
				usleep( (int) round( $delay * 1000000 ) );
			}
			$result = self::attempt( $url, $json, $required_keys );
		}

		return $result;
	}

	/**
	 * One HTTP attempt, bounded by the deadline.
	 *
	 * @param string   $url           Full endpoint URL.
	 * @param string   $json          Encoded request body.
	 * @param string[] $required_keys Extra top-level keys the response must carry.
	 * @return array|\WP_Error
	 */
	private static function attempt( string $url, string $json, array $required_keys ) {
		self::arm();

		$timeout   = self::TIMEOUT;
		$remaining = self::remaining();
		if ( null !== $remaining ) {
			if ( $remaining < 1 ) {
				return self::budget_error();
			}
			$timeout = (int) min( self::TIMEOUT, ceil( $remaining ) );
		}

		$response = wp_remote_post(
			$url,
			[
				'timeout' => $timeout,
				'headers' => [
					'Content-Type' => 'application/json',
					'User-Agent'   => 'BlazeAiDiscovery/' . ( defined( 'BLAZEAID_VERSION' ) ? BLAZEAID_VERSION : '0.0.0' ),
				],
				'body'    => $json,
			]
		);

		if ( is_wp_error( $response ) ) {
			// A transport failure right at the deadline is the deadline.
			$left = self::remaining();
			if ( null !== $left && $left < 1 ) {
				return self::budget_error();
			}

			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 200 && $code < 300 ) {
			if ( ! self::is_json_response( $response ) || ! self::is_expected_payload( $data, $required_keys ) ) {
				return new \WP_Error(
					self::ERROR_BAD_PAYLOAD,
					__( 'Blaze Commerce cloud returned an unexpected response.', 'blaze-ai-discovery-for-woocommerce' ),
					[
						'status'  => $code,
						'notices' => [],
					]
				);
			}

			return $data;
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

	private static function budget_error(): \WP_Error {
		self::$budget_exhausted = true;

		return new \WP_Error(
			self::ERROR_BUDGET_EXHAUSTED,
			__( 'The cloud check did not finish within this request; it continues in the background.', 'blaze-ai-discovery-for-woocommerce' ),
			[
				'status'  => 0,
				'notices' => [],
			]
		);
	}

	/**
	 * Content-Type says JSON (application/json, application/problem+json, ...).
	 *
	 * @param array $response wp_remote_post() result.
	 */
	private static function is_json_response( array $response ): bool {
		$headers = wp_remote_retrieve_headers( $response );
		if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			$headers = $headers->getAll();
		}
		if ( ! is_array( $headers ) ) {
			return false;
		}

		$headers = array_change_key_case( $headers, CASE_LOWER );
		$type    = $headers['content-type'] ?? '';
		if ( is_array( $type ) ) {
			$type = implode( ',', $type );
		}
		$type = strtolower( (string) $type );

		return false !== strpos( $type, 'application/json' ) || false !== strpos( $type, '+json' );
	}

	/**
	 * Decoded body is an object (string keys) carrying `version` and every
	 * required key.
	 *
	 * @param mixed    $data          json_decode() result.
	 * @param string[] $required_keys Extra keys.
	 */
	private static function is_expected_payload( $data, array $required_keys ): bool {
		if ( ! is_array( $data ) || empty( $data ) ) {
			return false;
		}

		foreach ( array_merge( self::REQUIRED_KEYS, $required_keys ) as $key ) {
			if ( ! array_key_exists( $key, $data ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A failure worth one retry: connection-level error (not a timeout),
	 * 429, or any 5xx.
	 *
	 * @param mixed $result attempt() result.
	 */
	private static function is_transient( $result ): bool {
		if ( ! is_wp_error( $result ) ) {
			return false;
		}

		$code = $result->get_error_code();
		if ( in_array( $code, [ self::ERROR_BUDGET_EXHAUSTED, self::ERROR_BAD_PAYLOAD, 'consent_required' ], true ) ) {
			return false;
		}

		$data   = $result->get_error_data();
		$status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : null;

		if ( null !== $status && $status > 0 ) {
			return 429 === $status || $status >= 500;
		}

		// Transport error: retry unless it was a timeout.
		return 1 !== preg_match( '/timed? ?out|cURL error 28\b/i', $result->get_error_message() );
	}

	/**
	 * A retry fits when there is no deadline, or backoff plus a couple of
	 * seconds still fit before it.
	 */
	private static function can_retry(): bool {
		$remaining = self::remaining();
		if ( null === $remaining ) {
			return true;
		}

		return $remaining >= self::retry_delay() + self::RETRY_MIN_REMAINING;
	}

	/**
	 * Backoff before the single retry, seconds. `BLAZEAID_CLOUD_RETRY_DELAY`
	 * (a constant, used by the test runtime) sets the default of 1 s; the
	 * `blazeaid_cloud_retry_delay` filter can change it per site.
	 */
	private static function retry_delay(): float {
		$default = defined( 'BLAZEAID_CLOUD_RETRY_DELAY' ) ? (float) BLAZEAID_CLOUD_RETRY_DELAY : 1.0;

		/**
		 * Filter the backoff before the one retry of a failed cloud call.
		 *
		 * @param float $delay Seconds (0 disables the wait, not the retry).
		 */
		$delay = apply_filters( 'blazeaid_cloud_retry_delay', $default );

		return max( 0.0, (float) $delay );
	}
}
