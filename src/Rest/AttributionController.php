<?php
/**
 * REST controller for attribution dashboard data.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Database\Tables;

class AttributionController {

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		$namespace = 'blazeaid/v1';

		register_rest_route(
			$namespace,
			'/attribution/summary',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_summary' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => [
					'days' => [
						'type'    => 'integer',
						'default' => 30,
						'enum'    => [ 7, 30, 90 ],
					],
				],
			]
		);

		register_rest_route(
			$namespace,
			'/attribution/products',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_products' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => [
					'days'  => [
						'type'    => 'integer',
						'default' => 30,
					],
					'limit' => [
						'type'    => 'integer',
						'default' => 10,
					],
				],
			]
		);

		register_rest_route(
			$namespace,
			'/attribution/trend',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_trend' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => [
					'days' => [
						'type'    => 'integer',
						'default' => 30,
					],
				],
			]
		);
	}

	public function check_permission(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Summary: total visits + breakdown by platform.
	 */
	public function get_summary( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;

		$days      = absint( $request->get_param( 'days' ) );
		$days      = min( max( $days, 1 ), 365 );
		$threshold = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		// Total visits.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE visited_at >= %s',
				Tables::visits(),
				$threshold
			)
		);

		// By platform.
		$platforms = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT platform, COUNT(*) as count FROM %i WHERE visited_at >= %s GROUP BY platform ORDER BY count DESC',
				Tables::visits(),
				$threshold
			)
		);

		// AI-attributed orders.
		$order_stats = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COUNT(*) as order_count, COALESCE(SUM(order_total), 0) as revenue FROM %i WHERE attributed_at >= %s',
				Tables::orders(),
				$threshold
			)
		);

		return new \WP_REST_Response(
			[
				'total_visits' => $total,
				'platforms'    => $platforms,
				'orders'       => [
					'count'   => (int) ( $order_stats->order_count ?? 0 ),
					'revenue' => (float) ( $order_stats->revenue ?? 0 ),
				],
				'period_days'  => $days,
			]
		);
	}

	/**
	 * Top products visited from AI referrals.
	 */
	public function get_products( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;

		$days      = absint( $request->get_param( 'days' ) );
		$days      = min( max( $days, 1 ), 365 );
		$limit     = min( absint( $request->get_param( 'limit' ) ), 50 );
		$threshold = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT product_id, COUNT(*) as visit_count
				FROM %i
				WHERE visited_at >= %s AND product_id IS NOT NULL AND product_id > 0
				GROUP BY product_id
				ORDER BY visit_count DESC
				LIMIT %d',
				Tables::visits(),
				$threshold,
				$limit
			)
		);

		$products = [];
		foreach ( $rows as $row ) {
			$product = wc_get_product( $row->product_id );
			if ( ! $product ) {
				continue;
			}

			$products[] = [
				'product_id'  => (int) $row->product_id,
				'name'        => $product->get_name(),
				'url'         => get_permalink( $row->product_id ),
				'visit_count' => (int) $row->visit_count,
			];
		}

		return new \WP_REST_Response( $products );
	}

	/**
	 * Daily visit trend for chart.
	 */
	public function get_trend( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;

		$days      = absint( $request->get_param( 'days' ) );
		$days      = min( max( $days, 1 ), 365 );
		$threshold = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DATE(visited_at) as date, platform, COUNT(*) as count
				FROM %i
				WHERE visited_at >= %s
				GROUP BY DATE(visited_at), platform
				ORDER BY date ASC',
				Tables::visits(),
				$threshold
			)
		);

		return new \WP_REST_Response( $rows );
	}
}
