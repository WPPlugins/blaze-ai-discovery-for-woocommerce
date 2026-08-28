<?php
/**
 * Fix-instruction links for detected crawler-blocking layers. Content lives
 * on blazecommerce.io (one FAQ page per layer) so it can be updated without
 * a plugin release; this class only maps a detected layer to its URL.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\CrawlerAccess;

defined( 'ABSPATH' ) || exit;

class FixLinks {

	/**
	 * Layer key => canonical fix URL. Single source of truth; no fix URL
	 * may be hardcoded anywhere else. Overridable via the blazeaid_fix_urls
	 * filter.
	 */
	public const MAP = [
		'cloudflare' => 'https://blazecommerce.io/faq/allow-ai-crawlers-cloudflare/',
		'wordfence'  => 'https://blazecommerce.io/faq/wordfence-blocking-ai-crawlers/',
		'sucuri'     => 'https://blazecommerce.io/faq/sucuri-firewall-ai-crawlers/',
		'kinsta'     => 'https://blazecommerce.io/faq/kinsta-ai-crawlers/',
		'robots'     => 'https://blazecommerce.io/faq/robots-txt-ai-crawlers/',
		'unknown'    => 'https://blazecommerce.io/faq/store-invisible-to-chatgpt/',
	];

	private const LABELS = [
		'cloudflare' => 'How to fix this (Cloudflare)',
		'wordfence'  => 'How to fix this (Wordfence)',
		'sucuri'     => 'How to fix this (Sucuri)',
		'kinsta'     => 'How to fix this (Kinsta)',
		'robots'     => 'How to fix this (robots.txt)',
		'unknown'    => 'How to fix this (Unknown)',
	];

	/**
	 * Resolve a verdict (status + detected vendor/host) to a fix-link layer key.
	 *
	 * $status is one of Verdict's five status values. blocked_robots always
	 * wins (crawlers honour robots.txt regardless of the edge). allowed and
	 * unknown statuses always resolve to 'unknown' — the fix link is only
	 * meaningful when something is actually blocking or challenging the
	 * crawler, even though a layer key is always returned. For
	 * blocked_edge/challenged, kinsta beats cloudflare (Kinsta users have no
	 * Cloudflare dashboard; Kinsta always fronts with Cloudflare, so a
	 * cloudflare vendor fingerprint alongside kinsta hosting still resolves
	 * to kinsta).
	 *
	 * @param string      $status Verdict status: allowed|blocked_robots|blocked_edge|challenged|unknown.
	 * @param string|null $vendor Fingerprint vendor from the probe (cloudflare|wordfence|sucuri|kinsta|null).
	 * @param string|null $host   Edge/hosting layer from the plugin's own self-fetch (cloudflare|sucuri|kinsta|null).
	 */
	public static function resolve( string $status, ?string $vendor, ?string $host ): string {
		if ( 'blocked_robots' === $status ) {
			return 'robots';
		}

		if ( ! in_array( $status, [ 'blocked_edge', 'challenged' ], true ) ) {
			return 'unknown';
		}

		if ( 'kinsta' === $vendor || 'kinsta' === $host ) {
			return 'kinsta';
		}

		if ( 'cloudflare' === $vendor || 'cloudflare' === $host ) {
			return 'cloudflare';
		}

		if ( 'wordfence' === $vendor ) {
			return 'wordfence';
		}

		if ( 'sucuri' === $vendor ) {
			return 'sucuri';
		}

		return 'unknown';
	}

	/**
	 * Fix-instruction URL for a layer, with UTM parameters appended. The
	 * result is passed through esc_url_raw() so a filtered map cannot inject
	 * a javascript: (or other non-web) scheme; callers still esc_url() at
	 * render time.
	 */
	public static function url( string $layer ): string {
		/**
		 * Filter the fix-link URL map. Overrides individual entries; the
		 * default map is passed as $urls.
		 *
		 * @param array<string, string> $urls Layer key => URL.
		 */
		$urls = apply_filters( 'blazeaid_fix_urls', self::MAP );

		$base = $urls[ $layer ] ?? ( $urls['unknown'] ?? self::MAP['unknown'] );

		return esc_url_raw(
			self::append_query_args(
				$base,
				[
					'utm_source'   => 'blaze-ai-discovery',
					'utm_medium'   => 'plugin',
					'utm_campaign' => 'fix-links',
					'utm_content'  => $layer,
				]
			)
		);
	}

	/**
	 * Human-readable link text for a layer: "How to fix this (Layer name)".
	 */
	public static function label( string $layer ): string {
		return self::LABELS[ $layer ] ?? self::LABELS['unknown'];
	}

	/**
	 * Pure query-string appender (add_query_arg() is a WordPress function
	 * and isn't available where this is unit tested).
	 *
	 * @param array<string, string> $params
	 */
	private static function append_query_args( string $url, array $params ): string {
		$pairs = [];
		foreach ( $params as $key => $value ) {
			$pairs[] = rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value );
		}

		$separator = ( false === strpos( $url, '?' ) ) ? '?' : '&';

		return $url . $separator . implode( '&', $pairs );
	}
}
