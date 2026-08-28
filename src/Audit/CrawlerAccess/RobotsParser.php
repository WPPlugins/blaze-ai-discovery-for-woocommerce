<?php
/**
 * RFC 9309 robots.txt parser. Pure PHP: no WordPress calls, no I/O.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\CrawlerAccess;

defined( 'ABSPATH' ) || exit;

class RobotsParser {

	/**
	 * Parse a robots.txt document into queryable rules.
	 *
	 * @param string $robots Raw robots.txt contents.
	 */
	public static function parse( string $robots ): RobotsRules {
		if ( 0 === strpos( $robots, "\xEF\xBB\xBF" ) ) {
			// Strip a UTF-8 BOM; otherwise it glues onto the first "User-agent"
			// token and the file's first group silently fails to match anything.
			$robots = substr( $robots, 3 );
		}

		$lines = preg_split( '/\r\n|\r|\n/', $robots );
		if ( false === $lines ) {
			$lines = [];
		}

		$groups         = [];
		$current        = null;
		$in_agent_block = false;

		foreach ( $lines as $line ) {
			$line = self::strip_comment( $line );
			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			$colon = strpos( $line, ':' );
			if ( false === $colon ) {
				continue;
			}

			$field = strtolower( trim( substr( $line, 0, $colon ) ) );
			$value = trim( substr( $line, $colon + 1 ) );

			if ( 'user-agent' === $field ) {
				if ( null !== $current && $in_agent_block ) {
					$current['agents'][] = $value;
					continue;
				}

				if ( null !== $current ) {
					$groups[] = $current;
				}

				$current        = [
					'agents' => [ $value ],
					'rules'  => [],
				];
				$in_agent_block = true;
				continue;
			}

			if ( 'allow' === $field || 'disallow' === $field ) {
				if ( null === $current ) {
					// A rule with no preceding User-agent line is malformed; ignore it.
					continue;
				}

				$in_agent_block         = false;
				$current['rules'][]     = [
					'type' => $field,
					'path' => $value,
				];
				continue;
			}

			// Other directives (Sitemap, Crawl-delay, etc.) are irrelevant here.
		}

		if ( null !== $current ) {
			$groups[] = $current;
		}

		return new RobotsRules( $groups );
	}

	/**
	 * Strip a robots.txt comment (from the first unescaped '#' to end of line).
	 */
	private static function strip_comment( string $line ): string {
		$hash = strpos( $line, '#' );
		if ( false === $hash ) {
			return $line;
		}

		return substr( $line, 0, $hash );
	}
}
