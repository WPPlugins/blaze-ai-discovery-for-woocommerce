<?php
/**
 * Transient-backed cache for cloud response payloads.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Cloud;

defined( 'ABSPATH' ) || exit;

class PayloadCache {

	private const PREFIX = 'blazeaid_pc_';

	/**
	 * @param string $key Cache key (without the transient prefix).
	 * @return array|null Cached payload, or null on a miss.
	 */
	public static function get( string $key ): ?array {
		$value = get_transient( self::PREFIX . $key );
		return is_array( $value ) ? $value : null;
	}

	/**
	 * @param string $key     Cache key (without the transient prefix).
	 * @param array  $payload Payload to cache.
	 * @param int    $ttl     Time to live, in seconds.
	 */
	public static function set( string $key, array $payload, int $ttl ): void {
		set_transient( self::PREFIX . $key, $payload, $ttl );
	}

	/**
	 * @param string $key Cache key (without the transient prefix).
	 */
	public static function delete( string $key ): void {
		delete_transient( self::PREFIX . $key );
	}
}
