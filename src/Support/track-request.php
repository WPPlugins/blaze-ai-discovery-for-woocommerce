<?php
/**
 * Pure helper: is this request exactly our public tracking beacon?
 *
 * @package BlazeAiDiscovery
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'blazeaid_is_track_request' ) ) {
	/**
	 * @param string      $method     HTTP method.
	 * @param string      $uri        Raw request URI (path + query).
	 * @param string|null $rest_route Value of ?rest_route= if present.
	 */
	function blazeaid_is_track_request( string $method, string $uri, ?string $rest_route ): bool {
		if ( 'POST' !== strtoupper( $method ) ) {
			return false;
		}
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );

		// Compare against the decoded path (the webserver decodes %2E etc. before routing).
		// A percent sign surviving one decode means double-encoding — fail closed.
		$path = rawurldecode( $path );
		if ( false !== strpos( $path, '%' ) ) {
			return false;
		}

		// Any .php segment other than a final index.php means a real script (wp-login.php etc.)
		// is executing with PATH_INFO — never unhook for those.
		$without_index = preg_replace( '#/index\.php$#', '', $path );
		if ( false !== stripos( $without_index, '.php' ) ) {
			return false;
		}

		// Pretty permalinks: /[subdir/...]/wp-json/blazeaid/v1/track[/]
		if ( preg_match( '#^(?:/[^/]+)*/wp-json/blazeaid/v1/track/?$#', $path ) ) {
			return true;
		}

		// Plain permalinks: /[subdir/...]/index.php?rest_route=/blazeaid/v1/track or /?rest_route=...
		if ( null !== $rest_route && '/blazeaid/v1/track' === rtrim( $rest_route, '/' ) ) {
			return (bool) preg_match( '#^(?:/[^/]+)*/(?:index\.php)?$#', $path ) || '' === $path;
		}
		return false;
	}
}

if ( ! function_exists( 'blazeaid_current_request_is_track' ) ) {
	/** Reads the superglobals and delegates to the pure matcher. Do NOT pre-sanitize the URI: sanitize_text_field() strips %xx octets. */
	function blazeaid_current_request_is_track(): bool {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see blazeaid_is_track_request().
		$route  = isset( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		return blazeaid_is_track_request( $method, $uri, $route );
	}
}
