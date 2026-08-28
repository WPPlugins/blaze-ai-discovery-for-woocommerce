<?php
/**
 * Parsed robots.txt groups, queryable per crawler token/path.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\CrawlerAccess;

defined( 'ABSPATH' ) || exit;

class RobotsRules {

	public const ALLOWED             = 'allowed';
	public const DISALLOWED_NAMED    = 'disallowed_named';
	public const DISALLOWED_WILDCARD = 'disallowed_wildcard';
	public const NO_RULES            = 'no_rules';

	/**
	 * @var array<int, array{agents: string[], rules: array<int, array{type: string, path: string}>}>
	 */
	private array $groups;

	/**
	 * @param array<int, array{agents: string[], rules: array<int, array{type: string, path: string}>}> $groups
	 */
	public function __construct( array $groups ) {
		$this->groups = $groups;
	}

	/**
	 * Evaluate whether a crawler token may fetch a given path.
	 *
	 * @param string $token Robots product token, e.g. "GPTBot".
	 * @param string $path  URL path to check, e.g. "/product/123".
	 */
	public function evaluate( string $token, string $path ): string {
		if ( empty( $this->groups ) ) {
			return self::NO_RULES;
		}

		$named_groups = [];
		foreach ( $this->groups as $group ) {
			foreach ( $group['agents'] as $agent ) {
				if ( '*' === $agent ) {
					continue;
				}
				if ( self::agent_matches_token( $agent, $token ) ) {
					$named_groups[] = $group;
					break;
				}
			}
		}

		$is_named = ! empty( $named_groups );

		if ( $is_named ) {
			$matching_groups = $named_groups;
		} else {
			$matching_groups = [];
			foreach ( $this->groups as $group ) {
				if ( in_array( '*', $group['agents'], true ) ) {
					$matching_groups[] = $group;
				}
			}
		}

		if ( empty( $matching_groups ) ) {
			return self::ALLOWED;
		}

		$rules = [];
		foreach ( $matching_groups as $group ) {
			foreach ( $group['rules'] as $rule ) {
				$rules[] = $rule;
			}
		}

		$decision = self::decide( $rules, $path );

		if ( null === $decision ) {
			return self::ALLOWED;
		}

		if ( 'allow' === $decision ) {
			return self::ALLOWED;
		}

		return $is_named ? self::DISALLOWED_NAMED : self::DISALLOWED_WILDCARD;
	}

	/**
	 * Pick the winning rule: longest matching path wins; Allow wins ties.
	 *
	 * @param array<int, array{type: string, path: string}> $rules
	 * @return string|null 'allow', 'disallow', or null if nothing matched.
	 */
	private static function decide( array $rules, string $path ): ?string {
		$best_length = -1;
		$best_type   = null;

		foreach ( $rules as $rule ) {
			if ( '' === $rule['path'] ) {
				// An empty Disallow (or Allow) value is a no-op.
				continue;
			}

			if ( ! self::path_matches( $rule['path'], $path ) ) {
				continue;
			}

			// Tie-break metric is the raw directive length (strlen of the path
			// pattern as written), not the length of text actually matched —
			// this mirrors Google's documented robots.txt specificity rule.
			$length = strlen( $rule['path'] );

			if ( $length > $best_length ) {
				$best_length = $length;
				$best_type   = $rule['type'];
			} elseif ( $length === $best_length && 'allow' === $rule['type'] ) {
				$best_type = 'allow';
			}
		}

		return $best_type;
	}

	/**
	 * Match a robots.txt path pattern (supports '*' wildcard, trailing '$' anchor)
	 * against a request path. Patterns match from the start of the path.
	 */
	private static function path_matches( string $pattern, string $path ): bool {
		$anchored = ( '' !== $pattern && '$' === substr( $pattern, -1 ) );
		$body     = $anchored ? substr( $pattern, 0, -1 ) : $pattern;

		$regex = preg_quote( $body, '#' );
		$regex = str_replace( '\*', '.*', $regex );

		$regex = '#^' . $regex . ( $anchored ? '$' : '' ) . '#';

		return 1 === preg_match( $regex, $path );
	}

	/**
	 * RFC 9309 product-token match: exact (case-insensitive) or the UA line
	 * is a case-insensitive prefix of the token.
	 */
	private static function agent_matches_token( string $agent, string $token ): bool {
		$agent = strtolower( $agent );
		$token = strtolower( $token );

		if ( '' === $agent ) {
			return false;
		}

		return $agent === $token || 0 === strpos( $token, $agent );
	}
}
