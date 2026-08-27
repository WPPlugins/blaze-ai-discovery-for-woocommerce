<?php

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Feed\ChatGptFeedGenerator;
use BlazeAiDiscovery\Feed\FeedValidator;

class FeedController {

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		$ns = 'blazeaid/v1';

		register_rest_route( $ns, '/feed/generate', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'generate' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( $ns, '/feed/status', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_status' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( $ns, '/feed/validate', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'validate' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );
	}

	public function check_permission(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	public function generate(): \WP_REST_Response {
		$path = ChatGptFeedGenerator::generate_file();

		if ( empty( $path ) ) {
			return new \WP_REST_Response( [ 'error' => 'Failed to generate feed file.' ], 500 );
		}

		$upload_dir = wp_upload_dir();
		$csv_path   = $upload_dir['basedir'] . '/blazeaid/chatgpt-product-feed.csv';
		$json_path  = $upload_dir['basedir'] . '/blazeaid/chatgpt-product-feed.json';

		return new \WP_REST_Response( [
			'message'       => __( 'Feed generated successfully.', 'blaze-ai-discovery-for-woocommerce' ),
			'download_url'  => file_exists( $csv_path ) ? ChatGptFeedGenerator::get_feed_url() : null,
			'json_url'      => file_exists( $json_path ) ? ChatGptFeedGenerator::get_json_url() : null,
			'product_count' => (int) get_option( 'blazeaid_feed_product_count', 0 ),
			'generated_at'  => get_option( 'blazeaid_feed_generated_at', '' ),
		] );
	}

	public function get_status(): \WP_REST_Response {
		$generated = get_option( 'blazeaid_feed_generated_at', '' );

		$upload_dir = wp_upload_dir();
		$csv_path   = $upload_dir['basedir'] . '/blazeaid/chatgpt-product-feed.csv';
		$json_path  = $upload_dir['basedir'] . '/blazeaid/chatgpt-product-feed.json';

		return new \WP_REST_Response( [
			'generated_at'  => $generated,
			'product_count' => (int) get_option( 'blazeaid_feed_product_count', 0 ),
			'download_url'  => file_exists( $csv_path ) ? ChatGptFeedGenerator::get_feed_url() : null,
			'json_url'      => file_exists( $json_path ) ? ChatGptFeedGenerator::get_json_url() : null,
		] );
	}

	public function validate(): \WP_REST_Response {
		$feed       = ChatGptFeedGenerator::generate();
		$validation = FeedValidator::validate( $feed );

		return new \WP_REST_Response( $validation );
	}
}
