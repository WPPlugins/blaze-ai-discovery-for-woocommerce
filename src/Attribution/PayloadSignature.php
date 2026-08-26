<?php
/**
 * Cache-compatible payload signature (replaces WordPress nonces).
 *
 * Uses md5(salt + payload) — same pattern as Independent Analytics.
 * Standard WordPress nonces break with page caching because they expire
 * and are embedded in cached HTML.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class PayloadSignature {

	private const SALT_OPTION = 'blazeaid_payload_salt';

	/**
	 * Generate a signature for a payload array.
	 *
	 * @param array $payload Data to sign.
	 * @return string MD5 signature.
	 */
	public static function generate( array $payload ): string {
		$salt = self::get_salt();
		return md5( $salt . wp_json_encode( $payload ) );
	}

	/**
	 * Validate an incoming signature against a payload.
	 *
	 * @param string $signature The signature to validate.
	 * @param array  $payload   The payload to check against.
	 * @return bool True if valid.
	 */
	public static function validate( string $signature, array $payload ): bool {
		$expected = self::generate( $payload );
		return hash_equals( $expected, $signature );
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
