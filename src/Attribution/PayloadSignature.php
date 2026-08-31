<?php
/**
 * Cache-compatible payload signature (replaces WordPress nonces).
 *
 * HMAC-SHA256 over a UTC day bucket + canonical JSON, prefixed with the
 * bucket it was issued in: `<issued>.<hmac>`. Standard WordPress nonces
 * break with page caching because they expire and are embedded in cached
 * HTML; a day-bucketed HMAC lets a page cached today still validate for a
 * month. A signature older than the window but still ours is re-issued
 * once per request so the tracker on a long-cached page can retry; the
 * renewed form `<issued>.<renewed>.<hmac>` keeps the original issue bucket,
 * and nothing is renewed past STALE_DAYS after that original issue — so a
 * scraped signature cannot be kept alive indefinitely by renewing it every
 * month.
 *
 * Signatures without a prefix (pages cached before 1.1.3) are verified by
 * trying each bucket of the window; they are gone from caches within
 * WINDOW_DAYS of the upgrade.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class PayloadSignature {

	private const SALT_OPTION = 'blazeaid_payload_salt';

	/** Buckets (UTC days) a signature stays valid for: covers pages cached for a month. */
	public const WINDOW_DAYS = 30;

	/**
	 * Days after the ORIGINAL issue in which a signature is still recognised
	 * as ours and re-issued, though no longer accepted as-is. Renewal never
	 * moves this bound.
	 */
	public const STALE_DAYS = 400;

	/** `<issued>.<hmac>` or `<issued>.<renewed>.<hmac>`; buckets are UTC Ymd. */
	private const PREFIXED = '/^(\d{8})(?:\.(\d{8}))?\.([0-9a-f]{64})$/';

	/** A signature from before 1.1.3: the bare HMAC. */
	private const PLAIN = '/^[0-9a-f]{64}$/';

	/**
	 * Sign a payload.
	 *
	 * @param array       $payload Data to sign.
	 * @param string|null $bucket  UTC Ymd the signature is valid from; defaults to today.
	 * @param string|null $issued  UTC Ymd of the original issue when renewing; defaults to $bucket.
	 * @return string `<issued>.<hmac>` (or `<issued>.<renewed>.<hmac>` when renewed).
	 */
	public static function generate( array $payload, ?string $bucket = null, ?string $issued = null ): string {
		$bucket = $bucket ?? gmdate( 'Ymd' );
		$issued = $issued ?? $bucket;
		$prefix = $issued === $bucket ? $issued : $issued . '.' . $bucket;

		return $prefix . '.' . self::hmac( $prefix, $payload );
	}

	/**
	 * Validate an incoming signature against a payload: the bucket it is
	 * valid from must be today's or one of the previous WINDOW_DAYS - 1 UTC
	 * day buckets (filterable via `blazeaid_signature_window_days`).
	 * Full-page caches routinely keep a product page for a week (LiteSpeed
	 * default) or until purged (WP Rocket, Cloudflare), so the window has
	 * to outlive them.
	 *
	 * @param string $signature The signature to validate.
	 * @param array  $payload   The payload to check against.
	 * @return bool True if valid.
	 */
	public static function validate( string $signature, array $payload ): bool {
		$parts = self::parse( $signature, $payload );
		if ( null !== $parts ) {
			return $parts['age'] >= 0 && $parts['age'] < self::window();
		}

		return null !== self::plain_bucket( $signature, $payload, 0, self::window() );
	}

	/**
	 * Whether a signature is one we issued for this payload, but older than
	 * the accepted window (a page cached longer than WINDOW_DAYS) — and
	 * still within STALE_DAYS of its original issue, so it may be renewed.
	 */
	public static function is_stale( string $signature, array $payload ): bool {
		return null !== self::stale_issue( $signature, $payload );
	}

	/**
	 * A fresh signature for the payload when the presented one is stale, so a
	 * tracker running on a long-cached page can retry once and recover. The
	 * fresh signature carries the original issue bucket forward, so the
	 * renewal chain ends STALE_DAYS after the first issue.
	 *
	 * @return string|null Fresh signature, or null when the presented one is not ours or too old to renew.
	 */
	public static function resign_if_stale( string $signature, array $payload ): ?string {
		$issued = self::stale_issue( $signature, $payload );

		return null === $issued ? null : self::generate( $payload, null, $issued );
	}

	private static function window(): int {
		return max( 1, (int) apply_filters( 'blazeaid_signature_window_days', self::WINDOW_DAYS ) );
	}

	/**
	 * The original issue bucket of a stale signature, or null when it is
	 * not ours, still valid, or past STALE_DAYS.
	 */
	private static function stale_issue( string $signature, array $payload ): ?string {
		$parts = self::parse( $signature, $payload );
		if ( null !== $parts ) {
			if ( $parts['age'] < self::window() ) {
				return null; // Valid (or from the future): nothing to renew.
			}
			$issued_age = self::age( $parts['issued'] );
			if ( null === $issued_age || $issued_age >= self::STALE_DAYS ) {
				return null;
			}
			return $parts['issued'];
		}

		return self::plain_bucket( $signature, $payload, self::window(), self::STALE_DAYS );
	}

	/**
	 * Verify a prefixed signature and read its buckets.
	 *
	 * @return array{issued: string, age: int}|null issued: original bucket; age: days since the bucket it is valid from. Null when malformed or not ours.
	 */
	private static function parse( string $signature, array $payload ): ?array {
		if ( 1 !== preg_match( self::PREFIXED, $signature, $m ) ) {
			return null;
		}
		$issued  = $m[1];
		$renewed = '' === ( $m[2] ?? '' ) ? null : $m[2];
		$prefix  = null === $renewed ? $issued : $issued . '.' . $renewed;

		if ( ! hash_equals( self::hmac( $prefix, $payload ), $m[3] ) ) {
			return null;
		}

		$age = self::age( $renewed ?? $issued );
		if ( null === $age || null === self::age( $issued ) ) {
			return null;
		}

		return [
			'issued' => $issued,
			'age'    => $age,
		];
	}

	/**
	 * Pre-1.1.3 form: constant-time comparison against every bucket from
	 * $from (inclusive) to $to (exclusive) days ago.
	 *
	 * @return string|null The matching bucket, or null.
	 */
	private static function plain_bucket( string $signature, array $payload, int $from, int $to ): ?string {
		if ( 1 !== preg_match( self::PLAIN, $signature ) ) {
			return null;
		}
		$now = time();
		for ( $i = $from; $i < $to; $i++ ) {
			$bucket = gmdate( 'Ymd', $now - $i * DAY_IN_SECONDS );
			if ( hash_equals( self::hmac( $bucket, $payload ), $signature ) ) {
				return $bucket;
			}
		}
		return null;
	}

	/**
	 * Whole UTC days from a Ymd bucket to today (negative for a future
	 * bucket), or null when it is not a calendar date.
	 */
	private static function age( string $bucket ): ?int {
		$year  = (int) substr( $bucket, 0, 4 );
		$month = (int) substr( $bucket, 4, 2 );
		$day   = (int) substr( $bucket, 6, 2 );
		if ( 8 !== strlen( $bucket ) || ! checkdate( $month, $day, $year ) ) {
			return null;
		}

		$then  = gmmktime( 0, 0, 0, $month, $day, $year );
		$today = gmmktime( 0, 0, 0, (int) gmdate( 'n' ), (int) gmdate( 'j' ), (int) gmdate( 'Y' ) );

		return (int) round( ( $today - $then ) / DAY_IN_SECONDS );
	}

	private static function hmac( string $prefix, array $payload ): string {
		return hash_hmac( 'sha256', $prefix . wp_json_encode( $payload ), self::get_salt() );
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
