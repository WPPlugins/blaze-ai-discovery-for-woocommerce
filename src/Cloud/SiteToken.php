<?php
/**
 * Per-site token used to verify plugin ↔ cloud requests.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Cloud;

defined( 'ABSPATH' ) || exit;

class SiteToken {

	public const OPTION = 'blazeaid_site_token';

	/**
	 * Return the site's token, generating and persisting one on first use.
	 */
	public static function get(): string {
		$token = get_option( self::OPTION );

		if ( is_string( $token ) && 1 === preg_match( '/^[0-9a-f]{64}$/', $token ) ) {
			return $token;
		}

		return self::regenerate();
	}

	/**
	 * Generate a new token, persist it, and return it.
	 */
	public static function regenerate(): string {
		$token = bin2hex( random_bytes( 32 ) );
		update_option( self::OPTION, $token, false );
		return $token;
	}
}
