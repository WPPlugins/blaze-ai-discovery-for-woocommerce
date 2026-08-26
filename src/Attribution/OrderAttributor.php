<?php
/**
 * Tags WooCommerce orders with AI attribution data.
 *
 * Reads from WC session (populated by CookieBridge) at checkout
 * and writes HPOS-compatible order meta + blazeaid_orders table row.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class OrderAttributor {

	public function register(): void {
		// HPOS-compatible hook — fires for all order types.
		add_action( 'woocommerce_checkout_order_created', [ $this, 'attribute_order' ], 10, 1 );
	}

	/**
	 * Attribute an order to an AI source if session has attribution data.
	 *
	 * @param \WC_Order $order The newly created order.
	 */
	public function attribute_order( \WC_Order $order ): void {
		$attribution = CookieBridge::get_from_session();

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
		$order->save();

		// Write to attribution orders table.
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
