<?php
/**
 * Public site-verification ping route.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Cloud\SiteToken;

class PingController {

	/** The ping route, anchored: nothing may precede or follow it. */
	private const ROUTE_PATTERN = '#^/blazeaid/v1/ping/?$#';

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );

		// Security plugins that reject every unauthenticated REST request
		// (401 rest_authentication_error) would make verification fail
		// with http_401; the ping carries no PII, so it is exempt.
		add_filter( 'rest_authentication_errors', [ $this, 'allow_anonymous_ping' ], PHP_INT_MAX );
	}

	public function register_routes(): void {
		register_rest_route( 'blazeaid/v1', '/ping', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'ping' ],
			'permission_callback' => '__return_true',
		] );
	}

	/**
	 * Public, no-PII identity check used by the cloud service to verify
	 * that a domain is actually running this plugin.
	 */
	public function ping(): \WP_REST_Response {
		$response = new \WP_REST_Response( [
			'plugin'  => 'blazeaid',
			'version' => defined( 'BLAZEAID_VERSION' ) ? BLAZEAID_VERSION : '',
			'token'   => SiteToken::get(),
		] );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * rest_authentication_errors: lift an anonymous-REST block for the ping
	 * route only. A WP_Error for any other route, and any non-error value
	 * (null = not decided, true = authenticated), passes through untouched.
	 *
	 * @param mixed       $result      Current authentication result.
	 * @param string|null $route       Seam for tests; null = detect from the request.
	 * @return mixed
	 */
	public function allow_anonymous_ping( $result, ?string $route = null ) {
		if ( ! is_wp_error( $result ) ) {
			return $result;
		}

		return self::is_ping_route( $route ?? self::current_route() ) ? null : $result;
	}

	/**
	 * Whether a REST route (`/blazeaid/v1/ping`), a `?rest_route=` request
	 * or a request URI (`/shop/wp-json/blazeaid/v1/ping?x=y`) targets the
	 * ping route and nothing else. The match is anchored on the route, so
	 * `/wp-json/other/route/blazeaid/v1/ping` and
	 * `?rest_route=/other/route/blazeaid/v1/ping` never qualify.
	 */
	public static function is_ping_route( string $route ): bool {
		$route = self::rest_route_of( $route );
		return '' !== $route && 1 === preg_match( self::ROUTE_PATTERN, $route );
	}

	/**
	 * Reduce a route, a `?rest_route=` request or a request URI to the REST
	 * route it addresses ('' when it is not a REST request at all).
	 */
	private static function rest_route_of( string $input ): string {
		if ( '' === $input ) {
			return '';
		}

		$parts = explode( '?', $input, 2 );
		$path  = $parts[0];
		if ( isset( $parts[1] ) ) {
			// Plain permalinks: /index.php?rest_route=/blazeaid/v1/ping.
			parse_str( $parts[1], $query );
			if ( isset( $query['rest_route'] ) && is_string( $query['rest_route'] ) ) {
				return '/' . ltrim( $query['rest_route'], '/' );
			}
		}

		// Pretty permalinks: everything through the first "/<prefix>/"
		// (a subdirectory install has a path before it).
		$prefix = '/' . trim( rest_get_url_prefix(), '/' ) . '/';
		$at     = strpos( $path, $prefix );
		if ( false !== $at ) {
			return '/' . substr( $path, $at + strlen( $prefix ) );
		}

		// Already a route (the rest_route query var).
		return '/' . ltrim( $path, '/' );
	}

	/**
	 * The REST route of the current request: the `rest_route` query var
	 * (pretty and plain permalinks alike) or, before it is parsed, the
	 * request URI.
	 */
	private static function current_route(): string {
		$route = '';
		if ( isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) && ! empty( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
			$route = (string) $GLOBALS['wp']->query_vars['rest_route'];
		}
		if ( '' === $route && isset( $_SERVER['REQUEST_URI'] ) ) {
			$route = (string) wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only ever matched against a fixed pattern below.
		}

		return sanitize_text_field( $route );
	}
}
