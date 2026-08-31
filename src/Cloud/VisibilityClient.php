<?php
/**
 * Fetches and caches the AI Visibility display payload from the cloud.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Cloud;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Feed\TargetCountries;

/**
 * Runs from Action Scheduler (VisibilityModule), never on a page load: the
 * REST controller only ever reads cached().
 */
final class VisibilityClient {

	public const CACHE_KEY = 'blazeaid_visibility';

	public const ENDPOINT = 'visibility';

	/** Option holding the UTC MySQL timestamp of the last refresh attempt. */
	public const OPTION_LAST_RUN = 'blazeaid_visibility_last_run';

	private const MIN_TTL = 3600;

	private const MAX_TTL = 31 * DAY_IN_SECONDS;

	private const ERROR_TTL = 3600;

	/**
	 * A 2xx that was not the display payload (an HTML error page, a
	 * challenge) is not cached as data; the local notice for it is kept
	 * only briefly so the next refresh retries soon.
	 */
	private const BAD_PAYLOAD_TTL = 300;

	/** Top-level keys the display payload must carry (on top of `version`). */
	private const REQUIRED_KEYS = [ 'sections' ];

	/**
	 * @return array|null Sanitised payload from the transient cache, or null.
	 */
	public static function cached(): ?array {
		return PayloadCache::get( self::CACHE_KEY );
	}

	/**
	 * Consent check, POST /v1/visibility, sanitise, cache with the payload's
	 * ttl (clamped to 1 h .. 31 days). On any error a locally built
	 * notices-only payload is cached for an hour instead so the page has
	 * something to show and the cloud is not hammered.
	 */
	public static function refresh(): array {
		if ( ! Consent::granted() ) {
			return self::notices_only( 'consent_off' );
		}

		$result = CloudClient::post( self::ENDPOINT, self::request_body(), self::REQUIRED_KEYS );
		update_option( self::OPTION_LAST_RUN, current_time( 'mysql', true ), false );

		if ( is_wp_error( $result ) ) {
			$data    = $result->get_error_data();
			$notices = ( is_array( $data ) && isset( $data['notices'] ) ) ? $data['notices'] : [];
			$ttl     = CloudClient::ERROR_BAD_PAYLOAD === $result->get_error_code() ? self::BAD_PAYLOAD_TTL : self::ERROR_TTL;
			$payload = self::notices_only( $result->get_error_code(), $notices, $ttl );
			PayloadCache::set( self::CACHE_KEY, $payload, $ttl );
			return $payload;
		}

		$payload        = PayloadSanitizer::sanitize( $result );
		$ttl            = min( self::MAX_TTL, max( self::MIN_TTL, $payload['ttl'] ) );
		$payload['ttl'] = $ttl;
		PayloadCache::set( self::CACHE_KEY, $payload, $ttl );

		return $payload;
	}

	/**
	 * Body fields the plugin adds; CloudClient merges site, site_token, plugin.
	 *
	 * @return array{domain: string, country: string, locale: string, categories: string[]}
	 */
	public static function request_body(): array {
		return [
			'domain'     => self::domain(),
			'country'    => TargetCountries::base_country(),
			'locale'     => (string) get_locale(),
			'categories' => self::top_categories(),
		];
	}

	/**
	 * Registrable host of home_url(): lowercased, one leading "www." removed.
	 */
	private static function domain(): string {
		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$host = is_string( $host ) ? strtolower( $host ) : '';
		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		return $host;
	}

	/**
	 * Names of the five best-stocked product categories (public taxonomy terms
	 * only), as literal text: WordPress stores term names entity-encoded
	 * ("Home &amp; Garden"), the service wants "Home & Garden".
	 *
	 * @return string[]
	 */
	private static function top_categories(): array {
		$terms = get_terms(
			[
				'taxonomy'   => 'product_cat',
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => 5,
				'hide_empty' => true,
			]
		);

		if ( ! is_array( $terms ) ) {
			return [];
		}

		$names = [];
		foreach ( $terms as $term ) {
			if ( ! is_object( $term ) || ! isset( $term->name ) ) {
				continue;
			}
			$name = html_entity_decode( wp_strip_all_tags( (string) $term->name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( '' !== $name ) {
				$names[] = $name;
			}
		}

		return array_slice( $names, 0, 5 );
	}

	/**
	 * Payload with no data, one local warning notice (keyed by error code)
	 * and any sanitised notices the service sent alongside the error.
	 *
	 * @param string $code    consent_off | site_verification_failed | rate_limited | disabled | blazeaid_bad_payload | http_error.
	 * @param array  $notices Server notices carried on the WP_Error.
	 * @param int    $ttl     Cache lifetime reported in the payload.
	 */
	private static function notices_only( string $code, array $notices = [], int $ttl = self::ERROR_TTL ): array {
		$texts = [
			'consent_off'                  => __( 'Cloud checks are not enabled for this site, so AI visibility data is not being fetched.', 'blaze-ai-discovery-for-woocommerce' ),
			'site_verification_failed'     => __( 'Blaze Commerce could not verify this site. Make sure the store is publicly reachable and try again.', 'blaze-ai-discovery-for-woocommerce' ),
			'rate_limited'                 => __( 'Rate limit reached for AI visibility refreshes. Please try again tomorrow.', 'blaze-ai-discovery-for-woocommerce' ),
			'disabled'                     => __( 'The AI visibility service is temporarily unavailable. Data will refresh automatically when it returns.', 'blaze-ai-discovery-for-woocommerce' ),
			CloudClient::ERROR_BAD_PAYLOAD => __( 'The AI visibility service answered with something other than a report (a network or firewall page, most likely). It will be retried shortly.', 'blaze-ai-discovery-for-woocommerce' ),
		];
		if ( ! isset( $texts[ $code ] ) ) {
			$code = 'http_error';
		}
		$text = $texts[ $code ] ?? __( 'AI visibility data could not be fetched right now. Please try again later.', 'blaze-ai-discovery-for-woocommerce' );

		$local = [
			'level' => 'warning',
			'code'  => $code,
			'text'  => $text,
		];

		return [
			'version'      => 1,
			'ttl'          => $ttl,
			'generated_at' => gmdate( 'c' ),
			'period'       => null,
			'notices'      => array_merge( [ $local ], PayloadSanitizer::notices( $notices ) ),
			'sections'     => [],
		];
	}
}
