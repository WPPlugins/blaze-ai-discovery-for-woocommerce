<?php
/**
 * Origin bot log lookup — has a given crawler token hit this site recently?
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\CrawlerAccess;

use BlazeAiDiscovery\Attribution\Platforms;
use BlazeAiDiscovery\Database\Tables;

defined( 'ABSPATH' ) || exit;

class OriginLog {

	/**
	 * Extract the known crawler UA token present in a user-agent string, if any.
	 *
	 * Matches against Platforms::bot_classes() keys (e.g. "GPTBot",
	 * "Claude-SearchBot"), longest token first, so a more specific token
	 * (e.g. "Claude-SearchBot") wins over a shorter one that could otherwise
	 * also appear in the same UA (e.g. "ClaudeBot").
	 *
	 * @param string $user_agent Raw user-agent string.
	 * @return string|null The matched token, or null if none matched.
	 */
	public static function token_from_user_agent( string $user_agent ): ?string {
		if ( '' === $user_agent ) {
			return null;
		}

		$tokens = array_keys( Platforms::bot_classes() );

		usort(
			$tokens,
			static function ( string $a, string $b ): int {
				return strlen( $b ) <=> strlen( $a );
			}
		);

		foreach ( $tokens as $token ) {
			if ( false !== stripos( $user_agent, $token ) ) {
				return $token;
			}
		}

		return null;
	}

	/**
	 * Most recent time a crawler token was logged at the origin (endpoint_log),
	 * within the given trailing window.
	 *
	 * @param string $token Robots/UA product token, e.g. "GPTBot".
	 * @param int    $days  Trailing window in days.
	 * @return string|null MySQL datetime string, or null if not seen.
	 */
	public static function last_seen( string $token, int $days = 14 ): ?string {
		global $wpdb;

		$table = Tables::endpoint_log();
		$like  = '%' . $wpdb->esc_like( $token ) . '%';
		// requested_at is written with current_time( 'mysql', true ) (UTC), so
		// the cutoff is computed in PHP as UTC too rather than relying on the
		// MySQL session time zone behind NOW().
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		$result = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(requested_at) FROM %i WHERE user_agent LIKE %s AND requested_at > %s", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder
				$table,
				$like,
				$since
			)
		);

		return $result ? (string) $result : null;
	}
}
