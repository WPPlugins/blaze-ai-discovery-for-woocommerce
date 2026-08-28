<?php
/**
 * "AI crawler access" audit row: per-crawler verdicts from robots.txt, the
 * origin bot log, and (with cloud consent) the outside-in probe.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\CrawlerAccess;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Attribution\Platforms;
use BlazeAiDiscovery\Audit\Checks\CheckInterface;
use BlazeAiDiscovery\Cloud\Consent;

class CrawlerAccessCheck implements CheckInterface {

	/** Crawlers judged by this row, in display order (spec §2.2). */
	private const CRAWLERS = [
		'GPTBot',
		'OAI-SearchBot',
		'ChatGPT-User',
		'ClaudeBot',
		'Claude-SearchBot',
		'PerplexityBot',
		'Google-Extended',
		'bingbot',
	];

	/**
	 * Robots-only tokens (spec §2.2 ruling, 2026-08-28): never probed and
	 * never in the origin log, so the verdict comes from rule 1 only. An
	 * `unknown` verdict is reported as `allowed / low`, and these tokens
	 * never count toward the row status aggregate.
	 */
	public const ROBOTS_ONLY_TOKENS = [ 'Google-Extended' ];

	/** Probe URLs in the order that should represent an egress path. */
	private const URL_PREFERENCE = [ 'home', 'product', 'robots' ];

	public function name(): string {
		return __( 'AI Crawler Access', 'blaze-ai-discovery-for-woocommerce' );
	}

	/**
	 * @return array{status: string, message: string, link?: array, crawlers: array, fix_links: array, probe: array}
	 */
	public function run(): array {
		$self    = null;
		$notice  = null;
		$payload = null;
		$product = self::product_url();

		try {
			$self = SelfFetch::probe();
		} catch ( \Throwable $e ) {
			$notice = 'internal_error';
		}

		$robots_state = self::robots_state( $self );
		$robots_body  = ( Signals::ROBOTS_OK === $robots_state && is_string( $self['robots'] ?? null ) ) ? $self['robots'] : null;
		$headers      = ( is_array( $self ) && is_array( $self['headers'] ?? null ) ) ? $self['headers'] : [];
		$fingerprint  = SelfFetch::fingerprint_headers( $headers );
		$cf_present   = $fingerprint['cf_present'];
		$host         = $fingerprint['host'];
		$rules        = null === $robots_body ? null : RobotsParser::parse( $robots_body );

		if ( null === $notice ) {
			if ( ! Consent::granted() ) {
				$notice = 'consent_off';
			} else {
				try {
					$response = ProbeClient::crawler_access( $this->probe_urls( $product ), $this->probed_crawlers() );
					if ( is_wp_error( $response ) ) {
						$notice = (string) $response->get_error_code();
					} elseif ( is_array( $response ) ) {
						$payload = $response;
					} else {
						$notice = 'http_error';
					}
				} catch ( \Throwable $e ) {
					$notice = 'internal_error';
				}
			}
		}

		$paths        = self::robots_paths( $product );
		$egress_order = self::egress_order( $payload );
		$control      = null === $payload ? null : self::collapse_by_egress( self::control_entries( $payload ), $egress_order );

		$crawlers = [];
		$layers   = [];
		$classes  = Platforms::bot_classes();

		foreach ( self::CRAWLERS as $token ) {
			$robots_only = self::is_robots_only( $token );
			$probe       = null;
			if ( null !== $payload && ! $robots_only ) {
				$probe = self::collapse_by_egress( self::crawler_entries( $payload, $token ), $egress_order );
				if ( empty( $probe ) ) {
					$probe = null;
				}
			}

			$last_seen = $this->last_seen( $token );
			$signals   = new Signals(
				null === $rules ? RobotsRules::NO_RULES : self::robots_result( $rules, $token, $paths ),
				$last_seen,
				$probe,
				null === $probe ? null : $control,
				$cf_present,
				$host,
				$robots_state
			);
			$verdict   = Verdict::for( $token, $signals );

			if ( $robots_only && Verdict::UNKNOWN === $verdict['status'] ) {
				$verdict = self::robots_only_allowed( $token, $verdict );
			}

			$crawlers[] = [
				'name'       => $token,
				'class'      => $classes[ $token ] ?? 'training',
				'verdict'    => $verdict['status'],
				'confidence' => $verdict['confidence'],
				'evidence'   => $verdict['evidence'],
				'layer'      => $verdict['layer'],
				'last_seen'  => $last_seen,
			];

			if ( in_array( $verdict['status'], [ Verdict::BLOCKED_ROBOTS, Verdict::BLOCKED_EDGE, Verdict::CHALLENGED ], true ) ) {
				$layers[] = $verdict['layer'];
			}
		}

		$fix_links = self::fix_links( $layers );

		$probe_summary = [
			'ran'       => null !== $payload,
			'egress'    => $egress_order,
			'probed_at' => ( null !== $payload && is_string( $payload['probed_at'] ?? null ) ) ? $payload['probed_at'] : null,
		];
		if ( null !== $notice ) {
			$probe_summary['notice'] = $notice;
		}

		$status = self::row_status( $crawlers );
		$result = [
			'status'        => $status,
			'message'       => self::message( $crawlers, $layers, $probe_summary, $status ),
			'crawlers'      => $crawlers,
			'fix_links'     => $fix_links,
			'probe'         => $probe_summary,
			'robots_status' => $robots_state,
		];

		if ( ! empty( $fix_links ) ) {
			$result['link'] = [
				'label' => $fix_links[0]['label'],
				'url'   => $fix_links[0]['url'],
			];
		}

		return $result;
	}

	/**
	 * How the self-fetch of robots.txt went, from SelfFetch::probe()'s
	 * result: ok (2xx, body parsed), missing (404/410 — no file, nothing
	 * disallows anyone), error (transport error, 5xx or anything else — the
	 * rules could not be evaluated, which is not the same as "no rules").
	 *
	 * @param mixed $fetched SelfFetch::probe() result, or null when it threw.
	 */
	public static function robots_state( $fetched ): string {
		if ( ! is_array( $fetched ) || ! isset( $fetched['robots_status'] ) || ! is_int( $fetched['robots_status'] ) ) {
			return Signals::ROBOTS_ERROR;
		}

		$status = $fetched['robots_status'];

		if ( $status >= 200 && $status < 300 && is_string( $fetched['robots'] ?? null ) ) {
			return Signals::ROBOTS_OK;
		}

		if ( 404 === $status || 410 === $status ) {
			return Signals::ROBOTS_MISSING;
		}

		return Signals::ROBOTS_ERROR;
	}

	/**
	 * Fallback vendor derivation from a compound fingerprint id, used only
	 * when the service response carries no `vendor` field. The vendor is the
	 * id's first segment, so every Cloudflare fingerprint (cloudflare_challenge,
	 * cloudflare_block, cloudflare_ai_block) maps to `cloudflare`. Vendors
	 * without a FixLinks layer (imunify) map to null.
	 */
	public static function vendor_from_fingerprint( ?string $fingerprint ): ?string {
		if ( null === $fingerprint || '' === $fingerprint ) {
			return null;
		}

		$prefix = strtolower( explode( '_', $fingerprint, 2 )[0] );

		return in_array( $prefix, [ 'cloudflare', 'wordfence', 'sucuri', 'kinsta' ], true ) ? $prefix : null;
	}

	/**
	 * Normalise a service-reported vendor to the FixLinks vocabulary
	 * (cloudflare|wordfence|sucuri|kinsta|null); imunify360 has no layer.
	 */
	private static function vendor_from_response( $vendor ): ?string {
		if ( ! is_string( $vendor ) || '' === $vendor ) {
			return null;
		}

		$vendor = strtolower( $vendor );

		return in_array( $vendor, [ 'cloudflare', 'wordfence', 'sucuri', 'kinsta' ], true ) ? $vendor : null;
	}

	/**
	 * Reduce the service's crawler × url × egress entries to one entry per
	 * egress path in the Signals shape ({egress, status, fingerprint, vendor,
	 * error}). Per path: no real response on any URL → transport error; a
	 * block/challenge on any URL → that blocked entry; otherwise the passing
	 * entry for the most representative URL (home, then product, then robots).
	 *
	 * @param array<int, array>  $entries      Raw service entries (one crawler, or the control set).
	 * @param string[]           $egress_order Egress labels in the order to emit.
	 * @return array<int, array{egress: string, status: ?int, fingerprint: ?string, vendor: ?string, error: ?string}>
	 */
	public static function collapse_by_egress( array $entries, array $egress_order ): array {
		$by_egress = [];
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$egress = ( isset( $entry['egress'] ) && is_string( $entry['egress'] ) && '' !== $entry['egress'] ) ? $entry['egress'] : 'unknown';

			$by_egress[ $egress ][] = self::normalise_entry( $entry );
		}

		$ordered = [];
		foreach ( $egress_order as $egress ) {
			if ( isset( $by_egress[ $egress ] ) ) {
				$ordered[ $egress ] = $by_egress[ $egress ];
				unset( $by_egress[ $egress ] );
			}
		}
		$ordered += $by_egress;

		$out = [];
		foreach ( $ordered as $egress => $list ) {
			$out[] = self::reduce_egress( (string) $egress, $list );
		}

		return $out;
	}

	/**
	 * @param array $entry Raw service entry.
	 * @return array{egress: string, url: string, status: ?int, fingerprint: ?string, vendor: ?string, error: ?string}
	 */
	private static function normalise_entry( array $entry ): array {
		$error       = ( isset( $entry['error'] ) && is_string( $entry['error'] ) && '' !== $entry['error'] ) ? $entry['error'] : null;
		$status      = ( null === $error && isset( $entry['status'] ) && is_numeric( $entry['status'] ) ) ? (int) $entry['status'] : null;
		$fingerprint = ( isset( $entry['fingerprint'] ) && is_string( $entry['fingerprint'] ) ) ? $entry['fingerprint'] : null;

		if ( array_key_exists( 'vendor', $entry ) ) {
			$vendor = self::vendor_from_response( $entry['vendor'] );
		} else {
			$vendor = self::vendor_from_fingerprint( $fingerprint );
		}

		return [
			'egress'      => ( isset( $entry['egress'] ) && is_string( $entry['egress'] ) ) ? $entry['egress'] : 'unknown',
			'url'         => ( isset( $entry['url'] ) && is_string( $entry['url'] ) ) ? $entry['url'] : '',
			'status'      => $status,
			'fingerprint' => $fingerprint,
			'vendor'      => $vendor,
			'error'       => $error,
		];
	}

	/**
	 * @param array<int, array{egress: string, url: string, status: ?int, fingerprint: ?string, vendor: ?string, error: ?string}> $entries
	 * @return array{egress: string, status: ?int, fingerprint: ?string, vendor: ?string, error: ?string}
	 */
	private static function reduce_egress( string $egress, array $entries ): array {
		$real = array_values( array_filter( $entries, static function ( array $entry ): bool {
			return is_int( $entry['status'] ) && null === $entry['error'];
		} ) );

		if ( empty( $real ) ) {
			$error = null;
			foreach ( $entries as $entry ) {
				if ( null !== $entry['error'] ) {
					$error = $entry['error'];
					break;
				}
			}

			return [
				'egress'      => $egress,
				'status'      => null,
				'fingerprint' => null,
				'vendor'      => null,
				'error'       => $error ?? 'timeout',
			];
		}

		// Verdict owns the block/challenge test so the two can never disagree.
		$blocked = array_values( array_filter( $real, [ Verdict::class, 'is_blocked' ] ) );
		$chosen  = self::prefer_url( empty( $blocked ) ? $real : $blocked );

		return [
			'egress'      => $egress,
			'status'      => $chosen['status'],
			'fingerprint' => $chosen['fingerprint'],
			'vendor'      => $chosen['vendor'],
			'error'       => null,
		];
	}

	/**
	 * @param array<int, array{url: string}> $entries Non-empty.
	 */
	private static function prefer_url( array $entries ): array {
		foreach ( self::URL_PREFERENCE as $url ) {
			foreach ( $entries as $entry ) {
				if ( $url === $entry['url'] ) {
					return $entry;
				}
			}
		}

		return $entries[0];
	}

	/**
	 * @return string[]
	 */
	private static function egress_order( ?array $payload ): array {
		if ( null === $payload ) {
			return [];
		}

		$order = [];
		if ( isset( $payload['egress'] ) && is_array( $payload['egress'] ) ) {
			foreach ( $payload['egress'] as $label ) {
				if ( is_string( $label ) && '' !== $label ) {
					$order[] = $label;
				}
			}
		}

		foreach ( array_merge( self::control_entries( $payload ), self::result_entries( $payload ) ) as $entry ) {
			if ( isset( $entry['egress'] ) && is_string( $entry['egress'] ) && '' !== $entry['egress'] && ! in_array( $entry['egress'], $order, true ) ) {
				$order[] = $entry['egress'];
			}
		}

		return $order;
	}

	private static function result_entries( array $payload ): array {
		return ( isset( $payload['results'] ) && is_array( $payload['results'] ) ) ? array_filter( $payload['results'], 'is_array' ) : [];
	}

	private static function control_entries( array $payload ): array {
		return ( isset( $payload['control'] ) && is_array( $payload['control'] ) ) ? array_filter( $payload['control'], 'is_array' ) : [];
	}

	private static function crawler_entries( array $payload, string $token ): array {
		return array_values( array_filter( self::result_entries( $payload ), static function ( array $entry ) use ( $token ): bool {
			return isset( $entry['crawler'] ) && is_string( $entry['crawler'] ) && 0 === strcasecmp( $entry['crawler'], $token );
		} ) );
	}

	/**
	 * One fix link per distinct layer: robots first, then edge layers in the
	 * order first encountered.
	 *
	 * @param string[] $layers Layer keys from every blocked/challenged verdict.
	 * @return array<int, array{layer: string, label: string, url: string}>
	 */
	private static function fix_links( array $layers ): array {
		// Two passes instead of usort(): PHP 7.4's usort is not stable, and
		// the edge layers must keep their first-encountered order.
		$distinct = in_array( 'robots', $layers, true ) ? [ 'robots' ] : [];
		foreach ( $layers as $layer ) {
			if ( 'robots' !== $layer && ! in_array( $layer, $distinct, true ) ) {
				$distinct[] = $layer;
			}
		}

		$links = [];
		foreach ( $distinct as $layer ) {
			$links[] = [
				'layer' => $layer,
				'label' => FixLinks::label( $layer ),
				'url'   => FixLinks::url( $layer ),
			];
		}

		return $links;
	}

	/**
	 * Any retrieval crawler blocked → fail; any challenged/unknown → warning;
	 * else pass. Robots-only tokens are excluded from the aggregate entirely
	 * (spec §2.2 ruling): they are training-class, so they cannot drive
	 * `fail`, and their only non-allowed verdict (`blocked_robots`) is
	 * surfaced through the robots fix link instead.
	 *
	 * @param array<int, array{name: string, class: string, verdict: string}> $crawlers
	 */
	private static function row_status( array $crawlers ): string {
		$status = 'pass';
		foreach ( $crawlers as $crawler ) {
			if ( self::is_robots_only( $crawler['name'] ) ) {
				continue;
			}
			if ( 'retrieval' === $crawler['class'] && 0 === strpos( $crawler['verdict'], 'blocked_' ) ) {
				return 'fail';
			}
			if ( in_array( $crawler['verdict'], [ Verdict::CHALLENGED, Verdict::UNKNOWN ], true ) ) {
				$status = 'warning';
			}
		}

		return $status;
	}

	/**
	 * @param array<int, array{name: string, class: string, verdict: string}> $crawlers
	 * @param string[]                                                        $layers  Layer keys from blocked/challenged verdicts.
	 * @param array{ran: bool, notice?: string}                               $probe
	 * @param string                                                          $status  Row status from row_status().
	 */
	private static function message( array $crawlers, array $layers, array $probe, string $status ): string {
		// Spec §2.3 (2026-08-28 amendment): only training-class crawlers are
		// blocked, so the row stays a pass (opting out of training is
		// legitimate) but the message must say so.
		$blocked_training = self::blocked_training_names( $crawlers );
		if ( 'pass' === $status && ! empty( $blocked_training ) ) {
			return sprintf(
				/* translators: 1: number of blocked training crawlers, 2: comma-separated crawler names, e.g. GPTBot */
				_n(
					'All AI shopping assistants can reach this store; %1$d training crawler blocked (%2$s).',
					'All AI shopping assistants can reach this store; %1$d training crawlers blocked (%2$s).',
					count( $blocked_training ),
					'blaze-ai-discovery-for-woocommerce'
				),
				count( $blocked_training ),
				implode( ', ', $blocked_training )
			);
		}

		$total   = count( $crawlers );
		$robots  = 0;
		$edge    = 0;
		$unclear = 0;

		foreach ( $crawlers as $crawler ) {
			if ( Verdict::BLOCKED_ROBOTS === $crawler['verdict'] ) {
				$robots++;
			} elseif ( Verdict::BLOCKED_EDGE === $crawler['verdict'] ) {
				$edge++;
			} elseif ( in_array( $crawler['verdict'], [ Verdict::CHALLENGED, Verdict::UNKNOWN ], true ) ) {
				$unclear++;
			}
		}

		if ( $robots > 0 && $edge > 0 ) {
			return sprintf(
				/* translators: 1: number of blocked crawlers, 2: total crawlers checked, 3: number blocked by robots.txt, 4: number blocked at the edge */
				__( '%1$d of %2$d AI crawlers are blocked (%3$d by robots.txt, %4$d at the edge).', 'blaze-ai-discovery-for-woocommerce' ),
				$robots + $edge,
				$total,
				$robots,
				$edge
			);
		}

		if ( $robots > 0 ) {
			return sprintf(
				/* translators: 1: number of blocked crawlers, 2: total crawlers checked */
				_n( '%1$d of %2$d AI crawlers is blocked by robots.txt.', '%1$d of %2$d AI crawlers are blocked by robots.txt.', $robots, 'blaze-ai-discovery-for-woocommerce' ),
				$robots,
				$total
			);
		}

		if ( $edge > 0 ) {
			return sprintf(
				/* translators: 1: number of blocked crawlers, 2: total crawlers checked, 3: name of the blocking layer, e.g. Cloudflare */
				_n( '%1$d of %2$d AI crawlers is blocked at the edge (%3$s).', '%1$d of %2$d AI crawlers are blocked at the edge (%3$s).', $edge, 'blaze-ai-discovery-for-woocommerce' ),
				$edge,
				$total,
				self::layer_name( self::first_edge_layer( $layers ) )
			);
		}

		if ( $unclear > 0 ) {
			if ( ! $probe['ran'] && 'consent_off' === ( $probe['notice'] ?? '' ) ) {
				return sprintf(
					/* translators: 1: number of unconfirmed crawlers, 2: total crawlers checked */
					__( 'Could not confirm access for %1$d of %2$d AI crawlers — enable cloud checks to test from outside your network.', 'blaze-ai-discovery-for-woocommerce' ),
					$unclear,
					$total
				);
			}

			if ( ! $probe['ran'] ) {
				return sprintf(
					/* translators: 1: number of unconfirmed crawlers, 2: total crawlers checked */
					__( 'Could not confirm access for %1$d of %2$d AI crawlers — the outside-in probe was unavailable.', 'blaze-ai-discovery-for-woocommerce' ),
					$unclear,
					$total
				);
			}

			return sprintf(
				/* translators: 1: number of unconfirmed crawlers, 2: total crawlers checked */
				__( '%1$d of %2$d AI crawlers may be challenged or could not be confirmed.', 'blaze-ai-discovery-for-woocommerce' ),
				$unclear,
				$total
			);
		}

		return sprintf(
			/* translators: %d: total crawlers checked */
			__( 'All %d AI crawlers can reach this store.', 'blaze-ai-discovery-for-woocommerce' ),
			$total
		);
	}

	/**
	 * Names of training-class crawlers with a `blocked_*` verdict, in display order.
	 *
	 * @param array<int, array{name: string, class: string, verdict: string}> $crawlers
	 * @return string[]
	 */
	private static function blocked_training_names( array $crawlers ): array {
		$names = [];
		foreach ( $crawlers as $crawler ) {
			if ( 'training' === $crawler['class'] && 0 === strpos( $crawler['verdict'], 'blocked_' ) ) {
				$names[] = $crawler['name'];
			}
		}

		return $names;
	}

	/**
	 * @param string[] $layers
	 */
	private static function first_edge_layer( array $layers ): string {
		foreach ( $layers as $layer ) {
			if ( 'robots' !== $layer ) {
				return $layer;
			}
		}

		return 'unknown';
	}

	private static function layer_name( string $layer ): string {
		switch ( $layer ) {
			case 'cloudflare':
				return 'Cloudflare';
			case 'wordfence':
				return 'Wordfence';
			case 'sucuri':
				return 'Sucuri';
			case 'kinsta':
				return 'Kinsta';
			default:
				return __( 'unidentified firewall', 'blaze-ai-discovery-for-woocommerce' );
		}
	}

	private static function is_robots_only( string $token ): bool {
		return in_array( $token, self::ROBOTS_ONLY_TOKENS, true );
	}

	/**
	 * Spec §2.2 ruling: a robots-only token that robots.txt does not
	 * disallow is `allowed / low` — there is no fetch to observe, so
	 * `unknown` would pin the row at warning forever.
	 *
	 * @param array{status: string, confidence: string, evidence: string[], layer: string} $verdict
	 * @return array{status: string, confidence: string, evidence: string[], layer: string}
	 */
	private static function robots_only_allowed( string $token, array $verdict ): array {
		return [
			'status'     => Verdict::ALLOWED,
			'confidence' => 'low',
			'evidence'   => [
				sprintf(
					/* translators: %s: robots.txt token, e.g. Google-Extended */
					__( 'robots.txt does not disallow %s (robots-only token, not a fetching crawler)', 'blaze-ai-discovery-for-woocommerce' ),
					$token
				),
			],
			'layer'      => $verdict['layer'],
		];
	}

	/**
	 * @return string[]
	 */
	private function probed_crawlers(): array {
		return array_values( array_diff( self::CRAWLERS, self::ROBOTS_ONLY_TOKENS ) );
	}

	/**
	 * @return array<string, string>
	 */
	private function probe_urls( ?string $product ): array {
		$urls = [
			'robots' => SelfFetch::robots_url(),
			'home'   => home_url( '/' ),
		];

		if ( null !== $product ) {
			$urls['product'] = $product;
		}

		return $urls;
	}

	/**
	 * Paths a crawler must be allowed to fetch: the site root plus one
	 * product page (a store-wide `Disallow: /product/` is still a block).
	 *
	 * @return string[]
	 */
	public static function robots_paths( ?string $product ): array {
		$paths = [ '/' ];

		if ( null !== $product ) {
			$path = wp_parse_url( $product, PHP_URL_PATH );
			if ( is_string( $path ) && '' !== $path && '/' !== $path ) {
				$paths[] = $path;
			}
		}

		return $paths;
	}

	/**
	 * Worst robots.txt result across the checked paths: a disallow on any
	 * path wins, a named group beats a wildcard one.
	 *
	 * @param string[] $paths
	 */
	public static function robots_result( RobotsRules $rules, string $token, array $paths ): string {
		$result = RobotsRules::NO_RULES;
		$rank   = [
			RobotsRules::NO_RULES            => 0,
			RobotsRules::ALLOWED             => 1,
			RobotsRules::DISALLOWED_WILDCARD => 2,
			RobotsRules::DISALLOWED_NAMED    => 3,
		];

		foreach ( $paths as $path ) {
			$candidate = $rules->evaluate( $token, $path );
			if ( ( $rank[ $candidate ] ?? 0 ) > ( $rank[ $result ] ?? 0 ) ) {
				$result = $candidate;
			}
		}

		return $result;
	}

	/**
	 * Permalink of one published, catalog-visible product, or null. Shared
	 * with Checks\RobotsTxt so both rows evaluate the same paths.
	 */
	public static function product_url(): ?string {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return null;
		}

		try {
			$products = wc_get_products( [
				'status'     => 'publish',
				'visibility' => 'visible',
				'limit'      => 1,
				'orderby'    => 'date',
				'order'      => 'DESC',
			] );
		} catch ( \Throwable $e ) {
			return null;
		}

		if ( ! is_array( $products ) || empty( $products ) ) {
			return null;
		}

		$product = reset( $products );
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_permalink' ) ) {
			return null;
		}

		$permalink = $product->get_permalink();

		return ( is_string( $permalink ) && '' !== $permalink ) ? $permalink : null;
	}

	private function last_seen( string $token ): ?string {
		try {
			return OriginLog::last_seen( $token );
		} catch ( \Throwable $e ) {
			return null;
		}
	}
}
