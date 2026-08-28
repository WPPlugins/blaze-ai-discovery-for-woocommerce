<?php
/**
 * Client for the /v1/crawler-access cloud probe, with a 24h host cache.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\CrawlerAccess;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Cloud\CloudClient;
use BlazeAiDiscovery\Cloud\PayloadCache;

class ProbeClient {

	private const DEFAULT_TTL = DAY_IN_SECONDS;

	/** Shortest cache lifetime the service may request. */
	private const MIN_TTL = 60;

	/**
	 * Fetch (or return a cached) crawler-access probe result for this site.
	 *
	 * @param array $urls     Map of label => URL/path to probe.
	 * @param array $crawlers Crawler token strings to probe with.
	 * @return array|\WP_Error
	 */
	public static function crawler_access( array $urls, array $crawlers ) {
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$key  = 'blazeaid_probe_' . md5( $host );

		$cached = PayloadCache::get( $key );
		if ( null !== $cached ) {
			return $cached;
		}

		$result = CloudClient::post( 'crawler-access', [
			'urls'     => $urls,
			'crawlers' => $crawlers,
		] );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		PayloadCache::set( $key, $result, self::clamp_ttl( $result['ttl'] ?? null ) );

		return $result;
	}

	/**
	 * Cache lifetime from the service's `ttl` field: a positive number is
	 * clamped to [MIN_TTL, DAY_IN_SECONDS]; anything else (missing,
	 * non-numeric, zero, negative) falls back to DEFAULT_TTL.
	 *
	 * @param mixed $ttl Raw `ttl` value from the response.
	 */
	public static function clamp_ttl( $ttl ): int {
		if ( ! is_numeric( $ttl ) || (float) $ttl <= 0 ) {
			return self::DEFAULT_TTL;
		}

		return max( self::MIN_TTL, min( DAY_IN_SECONDS, (int) $ttl ) );
	}
}
