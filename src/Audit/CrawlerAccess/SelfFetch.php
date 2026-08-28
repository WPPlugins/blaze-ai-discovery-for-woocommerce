<?php
/**
 * Self-request probe: fetch robots.txt and the home page as ourselves and
 * fingerprint the response headers for edge-security presence (Cloudflare,
 * Sucuri, Kinsta).
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\CrawlerAccess;

defined( 'ABSPATH' ) || exit;

class SelfFetch {

	/**
	 * Fetch robots.txt and the home page, and fingerprint the response headers.
	 *
	 * @return array{cf_present: bool, robots: ?string, robots_status: int, home_status: int, headers: array}
	 */
	public static function probe(): array {
		$args = [
			'timeout'     => 10,
			'redirection' => 3,
			'user-agent'  => self::user_agent(),
		];

		$robots_response = wp_remote_get( self::robots_url(), $args );
		$home_response   = wp_remote_get( home_url( '/' ), $args );

		$robots_status = is_wp_error( $robots_response ) ? 0 : (int) wp_remote_retrieve_response_code( $robots_response );
		$robots_body   = is_wp_error( $robots_response ) ? null : wp_remote_retrieve_body( $robots_response );

		$home_status = is_wp_error( $home_response ) ? 0 : (int) wp_remote_retrieve_response_code( $home_response );
		$headers     = is_wp_error( $home_response ) ? [] : self::headers_to_array( wp_remote_retrieve_headers( $home_response ) );

		$fingerprint = self::fingerprint_headers( $headers );

		return [
			'cf_present'    => $fingerprint['cf_present'],
			'robots'        => $robots_body,
			'robots_status' => $robots_status,
			'home_status'   => $home_status,
			'headers'       => $headers,
		];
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
