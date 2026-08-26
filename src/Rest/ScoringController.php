<?php
/**
 * REST controller for product scoring data.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Scoring\BatchScorer;
use BlazeAiDiscovery\Scoring\ScoreStore;

class ScoringController {

	private BatchScorer $batch_scorer;

	public function __construct( BatchScorer $batch_scorer ) {
		$this->batch_scorer = $batch_scorer;
	}

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		$ns = 'blazeaid/v1';

		register_rest_route( $ns, '/scores/summary', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_summary' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( $ns, '/scores/products', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_products' ],
			'permission_callback' => [ $this, 'check_permission' ],
			'args'                => [
				'page'      => [ 'type' => 'integer', 'default' => 1 ],
				'per_page'  => [ 'type' => 'integer', 'default' => 25 ],
				'orderby'   => [ 'type' => 'string', 'default' => 'total_score' ],
				'order'     => [ 'type' => 'string', 'default' => 'ASC' ],
				'min_score' => [ 'type' => 'integer' ],
				'max_score' => [ 'type' => 'integer' ],
			],
		] );

		register_rest_route( $ns, '/scores/product/(?P<id>\d+)', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_product' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( $ns, '/scores/recalculate', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'recalculate' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( $ns, '/scores/progress', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_progress' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );
	}

	public function check_permission(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	public function get_summary(): \WP_REST_Response {
		return new \WP_REST_Response( ScoreStore::aggregate() );
	}

	public function get_products( \WP_REST_Request $request ): \WP_REST_Response {
		$result = ScoreStore::query( [
			'page'      => $request->get_param( 'page' ),
			'per_page'  => $request->get_param( 'per_page' ),
			'orderby'   => $request->get_param( 'orderby' ),
			'order'     => $request->get_param( 'order' ),
			'min_score' => $request->get_param( 'min_score' ),
			'max_score' => $request->get_param( 'max_score' ),
		] );

		// Enrich with product names and decoded issues.
		foreach ( $result['items'] as &$item ) {
			$product = wc_get_product( (int) $item->product_id );
			$item->product_name = $product ? $product->get_name() : __( '(deleted)', 'blaze-ai-discovery-for-woocommerce' );
			$item->edit_url     = $product ? get_edit_post_link( $item->product_id, 'raw' ) : '';
			$item->issues       = json_decode( $item->issues ?? '[]', true ) ?: [];
		}

		$response = new \WP_REST_Response( $result['items'] );
		$response->header( 'X-WP-Total', $result['total'] );
		return $response;
	}

	public function get_product( \WP_REST_Request $request ): \WP_REST_Response {
		$id    = (int) $request->get_param( 'id' );
		$score = ScoreStore::get( $id );

		if ( ! $score ) {
			return new \WP_REST_Response( [ 'message' => 'Not scored yet' ], 404 );
		}

		$score->issues = json_decode( $score->issues, true ) ?: [];

		$product = wc_get_product( $id );
		$score->product_name = $product ? $product->get_name() : '';

		return new \WP_REST_Response( $score );
	}

	public function recalculate(): \WP_REST_Response {
		$this->batch_scorer->start();
		return new \WP_REST_Response( [
			'message'  => __( 'Batch scoring started.', 'blaze-ai-discovery-for-woocommerce' ),
			'progress' => BatchScorer::get_progress(),
		] );
	}

	public function get_progress(): \WP_REST_Response {
		$progress = BatchScorer::get_progress();
		return new \WP_REST_Response( $progress ?? [ 'status' => 'idle' ] );
	}
}
