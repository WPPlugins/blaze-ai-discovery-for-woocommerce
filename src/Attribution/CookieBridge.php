<?php
/**
 * Bridges AI attribution cookies to WooCommerce sessions.
 *
 * JS sets cookies on AI referral detection. This class reads them at
 * add-to-cart (always uncached) and stores attribution in the WC session
 * so it survives through to checkout.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class CookieBridge {

	private const COOKIE_SRC = 'blazeaid_src';
	private const COOKIE_TS  = 'blazeaid_ts';
	private const COOKIE_LP  = 'blazeaid_lp';
	private const SESSION_KEY = 'blazeaid_attribution';

	public function register(): void {
		// Transfer cookie data to WC session at add-to-cart (always uncached).
		add_action( 'woocommerce_add_to_cart', [ $this, 'transfer_to_session' ], 10, 0 );

		// Also check on cart page load as a fallback.
		add_action( 'woocommerce_before_cart', [ $this, 'transfer_to_session' ] );

		// And on checkout page load.
		add_action( 'woocommerce_before_checkout_form', [ $this, 'transfer_to_session' ] );
	}

	/**
	 * Read AI attribution cookies and store in WC session.
	 */
	public function transfer_to_session(): void {
		// Bail if no WC session available.
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}

		// Don't overwrite existing session attribution (first touch wins within session).
		$existing = WC()->session->get( self::SESSION_KEY );
		if ( ! empty( $existing ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput
		$source = isset( $_COOKIE[ self::COOKIE_SRC ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_SRC ] ) ) : '';
		$ts     = isset( $_COOKIE[ self::COOKIE_TS ] ) ? absint( $_COOKIE[ self::COOKIE_TS ] ) : 0;
		$lp     = isset( $_COOKIE[ self::COOKIE_LP ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_LP ] ) ) : '';
		// phpcs:enable

		if ( empty( $source ) ) {
			return;
		}

		WC()->session->set(
			self::SESSION_KEY,
			[
				'source'       => $source,
				'referred_at'  => $ts,
				'landing_page' => $lp,
			]
		);
	}

	/**
	 * Retrieve attribution data from WC session.
	 *
	 * @return array|null Attribution data or null if none.
	 */
	public static function get_from_session(): ?array {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return null;
		}

		$data = WC()->session->get( self::SESSION_KEY );
		return is_array( $data ) && ! empty( $data['source'] ) ? $data : null;
	}

	/**
	 * Clear attribution from session (after order is placed).
	 */
	public static function clear_session(): void {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION_KEY, null );
		}
	}
}
