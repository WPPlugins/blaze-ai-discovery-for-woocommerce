<?php
/**
 * Crawler-access verdict engine. Pure PHP, no WordPress calls — implements
 * design spec §2.3 (including the 2026-08-28 amendments) exactly, in
 * priority order.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\CrawlerAccess;

defined( 'ABSPATH' ) || exit;

class Verdict {

	public const ALLOWED        = 'allowed';
	public const BLOCKED_ROBOTS = 'blocked_robots';
	public const BLOCKED_EDGE   = 'blocked_edge';
	public const CHALLENGED     = 'challenged';
	public const UNKNOWN        = 'unknown';

	private const CONFIDENCE_HIGH   = 'high';
	private const CONFIDENCE_MEDIUM = 'medium';
	private const CONFIDENCE_LOW    = 'low';

	/** HTTP status codes treated as a block/challenge on their own. */
	private const BLOCKED_STATUS_CODES = [ 403, 406, 451, 429 ];

	private const ORIGIN_WINDOW_LABEL = 'within the last 14 days';

	/**
	 * Judge one crawler from its signals.
	 *
	 * Precondition: a transport error (timeout/connection failure) on a
	 * probe path is treated as *no data*, never as *blocked*.
	 *
	 * @return array{status: string, confidence: string, evidence: string[], layer: string}
	 */
	public static function for( string $crawler, Signals $s ): array {
		// Rule 1: robots.txt disallow — crawlers honour it regardless of the edge.
		if ( self::robots_disallows( $s->robots() ) ) {
			return self::result(
				self::BLOCKED_ROBOTS,
				self::CONFIDENCE_HIGH,
				[ sprintf( 'robots.txt disallows %s', $crawler ) ],
				null,
				$s->host()
			);
		}

		// Rule 3 (2026-08-28 amendment: outranks rule 2): a definitive block on
		// every probed path while the control passes. An origin sighting up to
		// 14 days old must not mask a block that is observable today.
		$edge_block = self::rule_3( $crawler, $s );
		if ( null !== $edge_block ) {
			return $edge_block;
		}

		// Rule 2: seen at the origin within the trailing window — overrides every remaining probe outcome.
		if ( null !== $s->last_seen() ) {
			return self::result(
				self::ALLOWED,
				self::CONFIDENCE_HIGH,
				[ sprintf( '%s was seen at the origin on %s (%s)', $crawler, $s->last_seen(), self::ORIGIN_WINDOW_LABEL ) ],
				null,
				$s->host()
			);
		}

		$probe = $s->probe();

		if ( empty( $probe ) ) {
			return self::result(
				self::UNKNOWN,
				self::CONFIDENCE_LOW,
				array_merge(
					self::baseline_evidence( $crawler, $s ),
					[ 'no crawler probe data is available (cloud checks off, the probe service is unavailable, or the request was rate-limited)' ]
				),
				null,
				$s->host()
			);
		}

		$real_probe    = self::filter_real( $probe );
		$blocked_probe = self::filter_blocked( $real_probe );
		$error_count   = count( $probe ) - count( $real_probe );

		// Blocked on one real path, no data (transport error) on another: not
		// enough real responses to confirm rule 3 or 4 — falls to rule 7.
		if ( $error_count > 0 && ! empty( $blocked_probe ) ) {
			return self::result(
				self::UNKNOWN,
				self::CONFIDENCE_LOW,
				array_merge(
					self::baseline_evidence( $crawler, $s ),
					[ sprintf( 'one path blocked %s and the other path returned no data (transport error); not enough evidence to confirm a verdict', $crawler ) ]
				),
				self::first_vendor( $blocked_probe ),
				$s->host()
			);
		}

		if ( ! empty( $blocked_probe ) ) {
			// From here, $error_count === 0 — every probed path is a real response.
			return self::verdict_for_blocked_crawler( $crawler, $s, $blocked_probe );
		}

		// No known block, but a real response outside 2xx/3xx (401, 500, 503,
		// ...) with no fingerprint: the origin/edge is refusing the crawler UA
		// without a recognisable block page. If a normal browser passes, that
		// is a crawler-specific challenge; otherwise the site is failing for
		// everyone and no verdict is safe.
		$odd = self::first_non_passing( $real_probe );
		if ( null !== $odd ) {
			$real_control = self::filter_real( $s->control() ?? [] );
			if ( ! empty( $real_control ) && 0 === self::control_blocked_count( $real_control ) ) {
				return self::result(
					self::CHALLENGED,
					self::CONFIDENCE_LOW,
					[ sprintf( 'server returned %d to the crawler user-agent only', $odd['status'] ) ],
					null,
					$s->host()
				);
			}

			return self::result(
				self::UNKNOWN,
				self::CONFIDENCE_LOW,
				array_merge(
					self::baseline_evidence( $crawler, $s ),
					[ sprintf( 'server returned %d to the crawler user-agent and a normal browser request did not pass either; no verdict possible', $odd['status'] ) ]
				),
				null,
				$s->host()
			);
		}

		// No blocking detected for the crawler on any real path.
		if ( 0 === count( $real_probe ) ) {
			// Every probed path errored — no data at all.
			return self::result(
				self::UNKNOWN,
				self::CONFIDENCE_LOW,
				array_merge(
					self::baseline_evidence( $crawler, $s ),
					[ 'every probed path timed out or failed to connect; no data available' ]
				),
				null,
				$s->host()
			);
		}

		if ( $error_count > 0 ) {
			// Rule 6b: at least one real (unblocked) response, the rest errored.
			return self::result(
				self::ALLOWED,
				self::CONFIDENCE_MEDIUM,
				[
					sprintf(
						'%s passed on at least one probed path; the %s path returned no data (transport error)',
						$crawler,
						implode( ', ', self::failed_egress_labels( $probe ) )
					),
				],
				null,
				$s->host()
			);
		}

		// Rule 6: passes on every real path, not seen at origin.
		return self::result(
			self::ALLOWED,
			self::CONFIDENCE_MEDIUM,
			[ sprintf( '%s passed on every probed path; not yet seen at the origin', $crawler ) ],
			null,
			$s->host()
		);
	}

	/**
	 * Rule 3: blocked/challenged on every probed path, every path a real
	 * response, and the control (a normal browser UA) passing on every real
	 * response. Returns null when the condition does not hold, so the
	 * caller can fall through to rule 2 and the rest.
	 *
	 * @return ?array{status: string, confidence: string, evidence: string[], layer: string}
	 */
	private static function rule_3( string $crawler, Signals $s ): ?array {
		$probe = $s->probe();
		if ( empty( $probe ) ) {
			return null;
		}

		$real_probe    = self::filter_real( $probe );
		$blocked_probe = self::filter_blocked( $real_probe );
		if ( count( $real_probe ) !== count( $probe ) || count( $blocked_probe ) !== count( $probe ) ) {
			return null;
		}

		$real_control = self::filter_real( $s->control() ?? [] );
		if ( empty( $real_control ) || 0 !== self::control_blocked_count( $real_control ) ) {
			return null;
		}

		// Medium confidence only when the block is (or is most likely) Cloudflare's:
		// a named non-Cloudflare vendor is definitive even behind a Cloudflare edge.
		$vendor     = self::first_vendor( $blocked_probe );
		$confidence = ( 'cloudflare' === $vendor || ( null === $vendor && $s->cf_present() ) ) ? self::CONFIDENCE_MEDIUM : self::CONFIDENCE_HIGH;
		$evidence   = [ sprintf( '%s is blocked or challenged on every probed path while a normal browser request passes', $crawler ) ];

		if ( null !== $s->last_seen() ) {
			$evidence[] = sprintf( '%s was seen at the origin on %s but blocked at the edge today', $crawler, $s->last_seen() );
		}

		return self::result( self::BLOCKED_EDGE, $confidence, $evidence, $vendor, $s->host() );
	}

	/**
	 * Rules 4–5: the crawler was blocked/challenged on at least one real
	 * probe path (no transport errors in the batch) and rule 3 did not
	 * fire. Decide on whether the control (desktop UA) passed and how many
	 * paths were blocked.
	 *
	 * @param array<int, array{egress: string, status: ?int, fingerprint: ?string, vendor: ?string, error: ?string}> $blocked_probe
	 */
	private static function verdict_for_blocked_crawler( string $crawler, Signals $s, array $blocked_probe ): array {
		$real_control    = self::filter_real( $s->control() ?? [] );
		$control_blocked = self::control_blocked_count( $real_control );

		if ( empty( $real_control ) ) {
			return self::result(
				self::UNKNOWN,
				self::CONFIDENCE_LOW,
				array_merge(
					self::baseline_evidence( $crawler, $s ),
					[ sprintf( 'the control fetch returned no data; cannot confirm whether blocking is specific to %s', $crawler ) ]
				),
				self::first_vendor( $blocked_probe ),
				$s->host()
			);
		}

		// Rule 5: the control (a normal browser UA) is also blocked/challenged.
		if ( $control_blocked > 0 ) {
			return self::result(
				self::UNKNOWN,
				self::CONFIDENCE_LOW,
				[ sprintf( 'site challenges all automated traffic, not just %s', $crawler ) ],
				null,
				$s->host()
			);
		}

		// Control passes on every real response and fewer than every path is
		// blocked (rule 3 would otherwise have fired before rule 2).
		// Rule 4: blocked on one real path only, control passes.
		return self::result(
			self::CHALLENGED,
			self::CONFIDENCE_LOW,
			[ 'edge filters on IP reputation; verified crawlers may pass — check the origin bot log' ],
			self::first_vendor( $blocked_probe ),
			$s->host()
		);
	}

	/**
	 * @return array{status: string, confidence: string, evidence: string[], layer: string}
	 */
	private static function result( string $status, string $confidence, array $evidence, ?string $vendor, ?string $host ): array {
		return [
			'status'     => $status,
			'confidence' => $confidence,
			'evidence'   => $evidence,
			'layer'      => FixLinks::resolve( $status, $vendor, $host ),
		];
	}

	private static function robots_disallows( string $robots ): bool {
		return in_array( $robots, [ RobotsRules::DISALLOWED_NAMED, RobotsRules::DISALLOWED_WILDCARD ], true );
	}

	/**
	 * @return string[]
	 */
	private static function baseline_evidence( string $crawler, Signals $s ): array {
		return [
			self::robots_evidence( $crawler, $s ),
			sprintf( '%s has not been seen at the origin %s', $crawler, self::ORIGIN_WINDOW_LABEL ),
		];
	}

	private static function robots_evidence( string $crawler, Signals $s ): string {
		if ( Signals::ROBOTS_MISSING === $s->robots_status() ) {
			return sprintf( 'no robots.txt (HTTP 404); nothing disallows %s', $crawler );
		}

		if ( Signals::ROBOTS_ERROR === $s->robots_status() ) {
			return 'robots.txt could not be fetched (transport error or server error); rules not evaluated';
		}

		if ( RobotsRules::NO_RULES === $s->robots() ) {
			return 'no robots.txt rules found';
		}

		return sprintf( 'robots.txt allows %s', $crawler );
	}

	/**
	 * @param array<int, array{status: ?int, error: ?string}> $entries
	 * @return array<int, array{status: ?int, error: ?string}>
	 */
	private static function filter_real( array $entries ): array {
		return array_values( array_filter( $entries, [ __CLASS__, 'is_real_response' ] ) );
	}

	/**
	 * @param array<int, array{status: ?int, fingerprint: ?string, vendor: ?string}> $entries
	 * @return array<int, array{status: ?int, fingerprint: ?string, vendor: ?string}>
	 */
	private static function filter_blocked( array $entries ): array {
		return array_values( array_filter( $entries, [ __CLASS__, 'is_blocked' ] ) );
	}

	/**
	 * A real response: an int status and no transport error.
	 *
	 * @param array{status: ?int, error: ?string} $result
	 */
	private static function is_real_response( array $result ): bool {
		$status = $result['status'] ?? null;
		$error  = $result['error'] ?? null;

		return is_int( $status ) && null === $error;
	}

	/**
	 * Blocked/challenged: a status commonly used for blocks/challenges, or
	 * any identified fingerprint/vendor at all (some WAFs return 200 with a
	 * JS challenge body). Public so CrawlerAccessCheck applies the same test
	 * when collapsing per-URL entries.
	 *
	 * @param array{status: ?int, fingerprint: ?string, vendor: ?string} $result
	 */
	public static function is_blocked( array $result ): bool {
		if ( in_array( $result['status'] ?? null, self::BLOCKED_STATUS_CODES, true ) ) {
			return true;
		}

		if ( ! empty( $result['vendor'] ) ) {
			return true;
		}

		$fingerprint = $result['fingerprint'] ?? null;

		return null !== $fingerprint && '' !== $fingerprint && 'none' !== strtolower( (string) $fingerprint );
	}

	/**
	 * Control passes: a real response in the 2xx/3xx range.
	 *
	 * @param array{status: ?int} $result
	 */
	private static function control_passes( array $result ): bool {
		$status = $result['status'];

		return $status >= 200 && $status < 400;
	}

	/**
	 * First real, unblocked crawler response outside the 2xx/3xx range, or
	 * null when every real response passed.
	 *
	 * @param array<int, array{status: ?int}> $real_probe
	 * @return ?array{status: ?int}
	 */
	private static function first_non_passing( array $real_probe ): ?array {
		foreach ( $real_probe as $entry ) {
			if ( ! self::control_passes( $entry ) ) {
				return $entry;
			}
		}

		return null;
	}

	/**
	 * Number of real control responses that did not pass.
	 *
	 * @param array<int, array{status: ?int}> $real_control
	 */
	private static function control_blocked_count( array $real_control ): int {
		return count( $real_control ) - count( array_filter( $real_control, [ __CLASS__, 'control_passes' ] ) );
	}

	/**
	 * @param array<int, array{vendor: ?string}> $entries
	 */
	private static function first_vendor( array $entries ): ?string {
		foreach ( $entries as $entry ) {
			if ( ! empty( $entry['vendor'] ) ) {
				return $entry['vendor'];
			}
		}

		return null;
	}

	/**
	 * @param array<int, array{egress: string, status: ?int, error: ?string}> $probe
	 * @return string[]
	 */
	private static function failed_egress_labels( array $probe ): array {
		$labels = [];

		foreach ( $probe as $entry ) {
			if ( ! self::is_real_response( $entry ) ) {
				$labels[] = $entry['egress'] ?? 'unknown';
			}
		}

		return $labels;
	}
}
