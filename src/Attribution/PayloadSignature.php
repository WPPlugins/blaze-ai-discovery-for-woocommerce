<?php
/**
 * Cache-compatible payload signature (replaces WordPress nonces).
 *
 * HMAC-SHA256 over a UTC day bucket + canonical JSON. Standard WordPress
 * nonces break with page caching because they expire and are embedded in
 * cached HTML; a day-bucketed HMAC lets a page cached today still validate
 * tomorrow while a scraped signature can't be replayed indefinitely.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class PayloadSignature {

	private const SALT_OPTION = 'blazeaid_payload_salt';

	/**
	 * HMAC-SHA256 over a UTC day bucket + canonical JSON. Cache-safe: a page cached
	 * today still validates for at least 48 hours (window = 3 buckets by default).
	 *
	 * @param array       $payload Data to sign.
	 * @param string|null $bucket  UTC Ymd; defaults to today.
	 * @return string HMAC-SHA256 hex signature.
	 */
	public static function generate( array $payload, ?string $bucket = null ): string {
		$bucket = $bucket ?? gmdate( 'Ymd' );
		return hash_hmac( 'sha256', $bucket . wp_json_encode( $payload ), self::get_salt() );
	}

	/**
	 * Validate an incoming signature against a payload, accepting today's, yesterday's,
	 * and the day before's UTC day bucket — a guaranteed window of at least 48 hours even
	 * for a page cached right before a UTC day boundary (filterable via
	 * `blazeaid_signature_window_days`).
	 *
	 * @param string $signature The signature to validate.
	 * @param array  $payload   The payload to check against.
	 * @return bool True if valid.
	 */
	public static function validate( string $signature, array $payload ): bool {
		$window = max( 1, (int) apply_filters( 'blazeaid_signature_window_days', 3 ) );
		for ( $i = 0; $i < $window; $i++ ) {
			$bucket = gmdate( 'Ymd', time() - $i * DAY_IN_SECONDS );
			if ( hash_equals( self::generate( $payload, $bucket ), $signature ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Get or create the salt.
	 */
	private static function get_salt(): string {
		$salt = get_option( self::SALT_OPTION, '' );

		if ( empty( $salt ) ) {
			$salt = wp_generate_password( 64, true, true );
			update_option( self::SALT_OPTION, $salt );
		}

		return $salt;
	}
}
