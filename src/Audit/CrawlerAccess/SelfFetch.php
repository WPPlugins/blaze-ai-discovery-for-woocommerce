<?php
/**
 * Self-request probe: fetch robots.txt, the home page and one product page
 * as ourselves and fingerprint the response headers for edge-security
 * presence (Cloudflare, Sucuri, Kinsta).
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\CrawlerAccess;

defined( 'ABSPATH' ) || exit;

class SelfFetch {

	/**
	 * Upper bound on the wall-clock time probe() may spend across its
	 * fetches (robots.txt, home page, one product page): the per-request
	 * timeout is 10 s, so a host that drops loopback traffic on the floor
	 * cannot turn three fetches into thirty seconds.
	 */
	public const TOTAL_BUDGET = 20;

	/** Per-request timeout, seconds. */
	private const REQUEST_TIMEOUT = 10;

	/**
	 * Fetch robots.txt, the home page and one published product page as
	 * ourselves, and fingerprint the response headers. The product page is
	 * the one CrawlerAccessCheck::product_url() picks (the newest published,
	 * catalog-visible product) so the crawler-access signals cover the page
	 * a shopping assistant actually reads, not just `/`.
	 *
	 * Edge fingerprints (cf_present, host) are taken from the home and
	 * product responses together; a header seen on either counts.
	 *
	 * @param string|null $product_url Product page to fetch; null looks one up, '' skips it.
	 * @return array{cf_present: bool, robots: ?string, robots_status: int, home_status: int, product_status: int, product_url: ?string, headers: array}
	 */
	public static function probe( ?string $product_url = null ): array {
		$started = microtime( true );

		if ( null === $product_url ) {
			$product_url = self::product_url();
		}
		if ( '' === $product_url ) {
			$product_url = null;
		}

		$robots_response  = self::fetch( self::robots_url(), $started );
		$home_response    = self::fetch( home_url( '/' ), $started );
		$product_response = null === $product_url ? null : self::fetch( $product_url, $started );

		$robots_status = self::status_of( $robots_response );
		$robots_body   = ( is_array( $robots_response ) ) ? wp_remote_retrieve_body( $robots_response ) : null;

		$home_status    = self::status_of( $home_response );
		$product_status = self::status_of( $product_response );

		// Home headers first; product headers fill in what home lacks.
		$headers = self::response_headers( $home_response );
		$seen    = array_change_key_case( $headers, CASE_LOWER );
		foreach ( self::response_headers( $product_response ) as $name => $value ) {
			if ( ! isset( $seen[ strtolower( $name ) ] ) ) {
				$headers[ $name ]             = $value;
				$seen[ strtolower( $name ) ] = $value;
			}
		}

		$fingerprint = self::fingerprint_headers( $headers );

		return [
			'cf_present'     => $fingerprint['cf_present'],
			'robots'         => $robots_body,
			'robots_status'  => $robots_status,
			'home_status'    => $home_status,
			'product_status' => $product_status,
			'product_url'    => $product_url,
			'headers'        => $headers,
		];
	}

	/**
	 * One self-fetch, its timeout cut to whatever is left of TOTAL_BUDGET
	 * (and of the cloud request deadline when an inline audit set one).
	 * Returns a WP_Error without a request once the budget is spent.
	 *
	 * @return array|\WP_Error
	 */
	private static function fetch( string $url, float $started ) {
		$remaining = self::TOTAL_BUDGET - ( microtime( true ) - $started );
		$deadline  = \BlazeAiDiscovery\Cloud\CloudClient::remaining();
		if ( null !== $deadline ) {
			$remaining = min( $remaining, $deadline );
		}

		if ( $remaining < 1 ) {
			return new \WP_Error( 'blazeaid_self_fetch_budget', __( 'Self-fetch budget exhausted.', 'blaze-ai-discovery-for-woocommerce' ) );
		}

		return wp_remote_get( $url, [
			'timeout'     => (int) min( self::REQUEST_TIMEOUT, ceil( $remaining ) ),
			'redirection' => 3,
			'user-agent'  => self::user_agent(),
		] );
	}

	/**
	 * Permalink of one published product for the self-fetch, or null when
	 * WooCommerce (or a product) is missing. Never throws.
	 */
	public static function product_url(): ?string {
		try {
			return CrawlerAccessCheck::product_url();
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * @param mixed $response wp_remote_get() result, or null when skipped.
	 */
	private static function status_of( $response ): int {
		return is_array( $response ) ? (int) wp_remote_retrieve_response_code( $response ) : 0;
	}

	/**
	 * @param mixed $response wp_remote_get() result, or null when skipped.
	 * @return array<string, string>
	 */
	private static function response_headers( $response ): array {
		return is_array( $response ) ? self::headers_to_array( wp_remote_retrieve_headers( $response ) ) : [];
	}

	/**
	 * HTTP statuses that mean something in front of WordPress (HTTP auth,
	 * a firewall, a bot challenge, an overloaded origin) answered the
	 * plugin's own request instead of the page. None of them says anything
	 * about what the page would serve, so a check must report "could not
	 * verify", never pass or fail.
	 */
	public const UNVERIFIABLE_STATUSES = [ 401, 403, 407, 429 ];

	/**
	 * Whether a self-fetch response cannot be read as the page's own answer:
	 * 401/403/407/429, any 5xx, or a Cloudflare challenge page (any status).
	 *
	 * @param mixed $response wp_remote_get() result.
	 * @return array{code: int, challenge: bool}|null Null when the response is the page's own answer (2xx, 404, ...).
	 */
	public static function unverifiable( $response ): ?array {
		if ( ! is_array( $response ) ) {
			return null;
		}

		$code      = (int) wp_remote_retrieve_response_code( $response );
		$challenge = self::is_challenge( $response );

		if ( ! $challenge && ! in_array( $code, self::UNVERIFIABLE_STATUSES, true ) && $code < 500 ) {
			return null;
		}

		return [
			'code'      => $code,
			'challenge' => $challenge,
		];
	}

	/**
	 * Cloudflare challenge fingerprint: the `cf-mitigated: challenge` header
	 * (managed / JS challenge, Bot Fight Mode), or the challenge page markup
	 * itself when the header was stripped.
	 *
	 * @param array $response wp_remote_get() result.
	 */
	public static function is_challenge( array $response ): bool {
		$headers = array_change_key_case( self::headers_to_array( wp_remote_retrieve_headers( $response ) ), CASE_LOWER );
		if ( isset( $headers['cf-mitigated'] ) && false !== stripos( (string) $headers['cf-mitigated'], 'challenge' ) ) {
			return true;
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( '' === $body ) {
			return false;
		}
		$head = substr( $body, 0, 8192 );

		return false !== strpos( $head, '/cdn-cgi/challenge-platform/' )
			|| false !== strpos( $head, 'cf-chl' )
			|| ( false !== stripos( $head, '<title>Just a moment...</title>' ) && false !== stripos( $head, 'cloudflare' ) );
	}

	/**
	 * The one sentence every loopback check uses for an unverifiable answer.
	 *
	 * @param array{code: int, challenge: bool} $info unverifiable() result.
	 */
	public static function unverifiable_message( array $info ): string {
		$message = sprintf(
			/* translators: %d: HTTP status code the site answered with */
			__( 'Could not verify — your site answered HTTP %d to the plugin\'s own request (password protection, firewall or bot challenge).', 'blaze-ai-discovery-for-woocommerce' ),
			$info['code']
		);

		if ( ! empty( $info['challenge'] ) ) {
			$message .= ' ' . __( 'A Cloudflare challenge page was detected.', 'blaze-ai-discovery-for-woocommerce' );
		}

		return $message;
	}

	/**
	 * The plugin's own self-fetch user-agent, carrying the shipped version.
	 */
	public static function user_agent(): string {
		return 'BlazeAiDiscovery/' . ( defined( 'BLAZEAID_VERSION' ) ? BLAZEAID_VERSION : '0.0.0' ) . ' (+https://blazecommerce.io)';
	}

	/**
	 * robots.txt lives at the host root, so for a subdirectory install
	 * (home_url() = https://example.com/shop) the URL must be built from the
	 * scheme and host alone, never by appending to the home path.
	 */
	public static function robots_url(): string {
		$home   = home_url( '/' );
		$parts  = wp_parse_url( $home );
		$scheme = ( is_array( $parts ) && isset( $parts['scheme'] ) && is_string( $parts['scheme'] ) && '' !== $parts['scheme'] ) ? $parts['scheme'] : 'https';
		$host   = ( is_array( $parts ) && isset( $parts['host'] ) && is_string( $parts['host'] ) ) ? $parts['host'] : '';

		if ( '' === $host ) {
			return home_url( '/robots.txt' );
		}

		if ( isset( $parts['port'] ) && is_int( $parts['port'] ) ) {
			$host .= ':' . $parts['port'];
		}

		return $scheme . '://' . $host . '/robots.txt';
	}

	/**
	 * Normalise wp_remote_retrieve_headers()'s return value (a
	 * CaseInsensitiveDictionary object, or a plain array) into a plain array.
	 *
	 * @param mixed $headers Whatever wp_remote_retrieve_headers() returned.
	 * @return array<string, string>
	 */
	private static function headers_to_array( $headers ): array {
		if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			return $headers->getAll();
		}

		return is_array( $headers ) ? $headers : [];
	}

	/**
	 * Derive edge-security presence from a response headers array. Pure —
	 * no WordPress calls, safe to unit test directly.
	 *
	 * cf_present reflects the Cloudflare `cf-ray` header alone. host names
	 * the detected hosting/edge layer, kinsta taking precedence over
	 * cloudflare (Kinsta fronts its sites with Cloudflare, but the fix
	 * belongs on the Kinsta side).
	 *
	 * @param array<string, string> $headers Response headers, any key case.
	 * @return array{cf_present: bool, host: ?string}
	 */
	public static function fingerprint_headers( array $headers ): array {
		$headers = array_change_key_case( $headers, CASE_LOWER );

		$cf_present = isset( $headers['cf-ray'] );

		$is_kinsta = false;
		foreach ( array_keys( $headers ) as $name ) {
			if ( 0 === strpos( $name, 'ki-' ) || 0 === strpos( $name, 'x-kinsta-' ) ) {
				$is_kinsta = true;
				break;
			}
		}

		if ( $is_kinsta ) {
			$host = 'kinsta';
		} elseif ( $cf_present ) {
			$host = 'cloudflare';
		} elseif ( isset( $headers['x-sucuri-id'] ) ) {
			$host = 'sucuri';
		} else {
			$host = null;
		}

		return [
			'cf_present' => $cf_present,
			'host'       => $host,
		];
	}
}
