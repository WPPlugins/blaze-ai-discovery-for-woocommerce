<?php
/**
 * Cookieless visitor identification via salted hash.
 *
 * Same approach as Independent Analytics: md5(salt + ip + user_agent).
 * GDPR-friendly — no PII stored, only an irreversible hash.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class VisitorIdentifier {

	private const SALT_OPTION = 'blazeaid_visitor_salt';

	/**
	 * Generate a visitor hash from the current request.
	 *
	 * @return string 32-char MD5 hash.
	 */
	public static function hash(): string {
		$salt = self::get_salt();
		$ip   = self::get_ip();
		$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		return md5( $salt . $ip . $ua );
	}

	/**
	 * Get the visitor's IP address, respecting proxies.
	 */
	private static function get_ip(): string {
		// Kinsta and most managed hosts set this correctly.
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$ips = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			return trim( $ips[0] );
		}

		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		return '';
	}

	/**
	 * Get or create the visitor salt.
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
