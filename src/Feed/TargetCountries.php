<?php
/**
 * Derives the ISO 3166-1 alpha-2 countries a store sells to.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Feed;

defined( 'ABSPATH' ) || exit;

class TargetCountries {

	/**
	 * Specific allowed countries if configured, else countries named in
	 * shipping zones, else the store base country.
	 *
	 * @return string[]
	 */
	public static function list(): array {
		$base = self::base_country();

		if ( 'specific' === get_option( 'woocommerce_allowed_countries' ) ) {
			$specific = (array) get_option( 'woocommerce_specific_allowed_countries', [] );
			$specific = array_values( array_filter( array_map( 'strtoupper', $specific ) ) );
			if ( ! empty( $specific ) ) {
				return $specific;
			}
		}

		$codes = [ $base ];
		if ( class_exists( '\WC_Shipping_Zones' ) ) {
			foreach ( \WC_Shipping_Zones::get_zones() as $zone ) {
				foreach ( $zone['zone_locations'] ?? [] as $location ) {
					if ( 'country' === $location->type ) {
						$codes[] = strtoupper( $location->code );
					} elseif ( 'state' === $location->type && false !== strpos( $location->code, ':' ) ) {
						$codes[] = strtoupper( substr( $location->code, 0, strpos( $location->code, ':' ) ) );
					}
				}
			}
		}

		return array_values( array_unique( array_filter( $codes ) ) );
	}

	public static function base_country(): string {
		$base = (string) get_option( 'woocommerce_default_country', '' );
		if ( false !== strpos( $base, ':' ) ) {
			$base = substr( $base, 0, strpos( $base, ':' ) );
		}
		return strtoupper( $base ?: 'US' );
	}
}
