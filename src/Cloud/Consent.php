<?php
/**
 * Single opt-in gate for every call to Blaze Commerce cloud services.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Cloud;

defined( 'ABSPATH' ) || exit;

class Consent {

	public const OPTION = 'blazeaid_cloud_consent';

	public static function granted(): bool {
		$state = get_option( self::OPTION, [] );
		return is_array( $state ) && ! empty( $state['granted'] );
	}

	/**
	 * True once the store owner has chosen either way.
	 */
	public static function decided(): bool {
		$state = get_option( self::OPTION, [] );
		return is_array( $state ) && array_key_exists( 'granted', $state );
	}

	public static function grant( int $user_id ): void {
		self::save( true, $user_id );

		/**
		 * Fires after cloud consent is granted so modules can drop any cached
		 * "nothing to do" answers and set their schedules up again.
		 *
		 * @param int $user_id The user who granted consent.
		 */
		do_action( 'blazeaid_consent_granted', $user_id );
	}

	public static function revoke( int $user_id ): void {
		self::save( false, $user_id );

		/**
		 * Fires after cloud consent is withdrawn so modules can tear down
		 * schedules and drop cloud-derived caches.
		 *
		 * @param int $user_id The user who revoked consent.
		 */
		do_action( 'blazeaid_consent_revoked', $user_id );
	}

	/**
	 * @return array{granted: bool, decided: bool, time: string|null}
	 */
	public static function state(): array {
		$state = get_option( self::OPTION, [] );
		return [
			'granted' => self::granted(),
			'decided' => self::decided(),
			'time'    => is_array( $state ) ? ( $state['time'] ?? null ) : null,
		];
	}

	private static function save( bool $granted, int $user_id ): void {
		update_option(
			self::OPTION,
			[
				'granted' => $granted,
				'user_id' => $user_id,
				'time'    => current_time( 'mysql', true ),
			],
			false
		);
	}
}
