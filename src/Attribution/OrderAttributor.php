<?php
/**
 * Tags WooCommerce orders with AI attribution data.
 *
 * Reads the attribution captured by the tracker (WC session first, the
 * tracker cookies as a fallback) when an order is created and writes
 * HPOS-compatible order meta plus a blazeaid_orders table row.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class OrderAttributor {

	/** Order meta set once an order has been through attribution (dedupes the two checkout hooks). */
	public const ATTRIBUTED_META = '_blazeaid_attributed';

	public function register(): void {
		// Shortcode checkout: fired by WC_Checkout::create_order().
		add_action( 'woocommerce_checkout_order_created', [ $this, 'attribute_order' ], 10, 1 );

		// Checkout block / Store API: fired by the Store API checkout routes,
		// which deliberately do not fire woocommerce_checkout_order_created.
		add_action( 'woocommerce_store_api_checkout_order_processed', [ $this, 'attribute_order' ], 10, 1 );
	}

	/**
	 * Attribute an order to an AI source if the session or the tracker
	 * cookies carry attribution data. Idempotent per order.
	 *
	 * @param \WC_Order $order The newly created order.
	 */
	public function attribute_order( \WC_Order $order ): void {
		if ( '' !== (string) $order->get_meta( self::ATTRIBUTED_META ) ) {
			return;
		}

		// The Store API never renders the checkout form, so the session may
		// be empty even though the tracker cookies are on the request.
		$attribution = CookieBridge::get_from_session() ?? CookieBridge::read_cookies();

		if ( null === $attribution ) {
			return;
		}

		$source      = sanitize_text_field( $attribution['source'] );
		$referred_at = absint( $attribution['referred_at'] );
		$landing     = sanitize_text_field( $attribution['landing_page'] ?? '' );

		// Write HPOS-compatible order meta.
		$order->update_meta_data( '_blazeaid_source', $source );
		$order->update_meta_data( '_blazeaid_referred_at', $referred_at );
		$order->update_meta_data( '_blazeaid_landing_page', $landing );
		$order->update_meta_data( self::ATTRIBUTED_META, 1 );
		$order->save();

		// Write to attribution orders table (order_id is unique there too).
		global $wpdb;

		$wpdb->insert(
			\BlazeAiDiscovery\Database\Tables::orders(),
			[
				'order_id'      => $order->get_id(),
				'platform'      => $source,
				'attributed_at' => current_time( 'mysql', true ),
				'order_total'   => $order->get_total(),
			],
			[ '%d', '%s', '%s', '%f' ]
		);

		// Clear session attribution (consumed).
		CookieBridge::clear_session();
	}
}
