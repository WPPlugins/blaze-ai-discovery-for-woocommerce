<?php
/**
 * Throttles and caps anonymous database writes (beacon, bot log, llms.txt log).
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class WriteGuard {

	/**
	 * True the first time a key is seen within $ttl seconds; false while the key is hot.
	 */
	public static function allow( string $key, int $ttl ): bool {
		$name = 'blazeaid_rl_' . md5( $key );
		if ( false !== get_transient( $name ) ) {
			return false;
		}
		set_transient( $name, 1, $ttl );
		return true;
	}

	/**
	 * Increments a per-table daily counter; false once $cap is reached.
	 */
	public static function under_daily_cap( string $table, int $cap ): bool {
		$name  = 'blazeaid_cap_' . $table . '_' . gmdate( 'Ymd' );
		$count = (int) get_transient( $name );
		if ( $count >= $cap ) {
			return false;
		}
		set_transient( $name, $count + 1, DAY_IN_SECONDS );
		return true;
	}
}
