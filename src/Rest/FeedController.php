<?php

namespace BlazeAiDiscovery\Rest;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Feed\ChatGptFeedGenerator;
use BlazeAiDiscovery\Feed\FeedScheduler;
use BlazeAiDiscovery\Feed\FeedStorage;
use BlazeAiDiscovery\Feed\FeedValidator;

class FeedController {

	/** Rows of the written CSV that GET /feed/validate checks. */
	public const VALIDATE_ROWS = 2000;

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		$ns = 'blazeaid/v1';

		register_rest_route( $ns, '/feed/generate', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'generate' ],
			'permission_callback' => [ $this, 'check_permission' ],
			'args'                => [
				'force' => [
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Generate on this request instead of queueing; honoured only for catalogues up to the inline limit.',
				],
			],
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

	/**
	 * Queue a feed run on Action Scheduler and answer 202 {queued, progress};
	 * the client polls GET /feed/status until progress.state is done or
	 * error. `{ force: true }` runs it on this request (200) when the
	 * catalogue is small enough to hydrate within a request's memory and
	 * time; the inline path is also used when Action Scheduler is missing.
	 *
	 * @param \WP_REST_Request|null $request Null only from direct callers (tests).
	 */
	public function generate( $request = null ): \WP_REST_Response {
		$force = is_object( $request ) && method_exists( $request, 'get_param' )
			? rest_sanitize_boolean( $request->get_param( 'force' ) )
			: false;

		$total     = ChatGptFeedGenerator::count_products();
		$scheduler = $this->scheduler_available();

		if ( ! $scheduler && $total > ChatGptFeedGenerator::INLINE_LIMIT ) {
			// Nothing can run this in the background, and running it on the
			// request would hit the memory or time limit part way through.
			return new \WP_REST_Response(
				[
					'error' => sprintf(
						/* translators: 1: number of products in the catalogue, 2: largest catalogue generated on a request */
						__( 'This catalogue has %1$s products, more than the %2$s a single request can generate, and Action Scheduler (part of WooCommerce) is not available to run it in the background. Make sure WooCommerce is active and up to date, then try again.', 'blaze-ai-discovery-for-woocommerce' ),
						number_format_i18n( $total ),
						number_format_i18n( ChatGptFeedGenerator::INLINE_LIMIT )
					),
					'code'  => 'blazeaid_feed_no_scheduler',
				] + $this->status_payload(),
				503
			);
		}

		$inline = ! $scheduler || ( $force && $total <= ChatGptFeedGenerator::INLINE_LIMIT );

		if ( $inline ) {
			$result = ChatGptFeedGenerator::generate_file();
			if ( is_wp_error( $result ) ) {
				$status = 'blazeaid_feed_running' === $result->get_error_code() ? 409 : 500;
				return new \WP_REST_Response(
					[
						'error' => $result->get_error_message(),
						'code'  => $result->get_error_code(),
					] + $this->status_payload(),
					$status
				);
			}
			return new \WP_REST_Response(
				[ 'message' => __( 'Feed generated successfully.', 'blaze-ai-discovery-for-woocommerce' ) ] + $this->status_payload()
			);
		}

		FeedScheduler::enqueue();
		ChatGptFeedGenerator::mark_queued();

		return new \WP_REST_Response( [ 'queued' => true ] + $this->status_payload(), 202 );
	}

	public function get_status(): \WP_REST_Response {
		return new \WP_REST_Response( $this->status_payload() );
	}

	/**
	 * Validate the written CSV, up to VALIDATE_ROWS rows, without loading
	 * the catalogue.
	 */
	public function validate(): \WP_REST_Response {
		$path = FeedStorage::csv_path();
		if ( ! file_exists( $path ) ) {
			return new \WP_REST_Response( FeedValidator::empty_result() + [ 'available' => false ] );
		}

		return new \WP_REST_Response( FeedValidator::validate_file( $path, self::VALIDATE_ROWS ) + [ 'available' => true ] );
	}

	/**
	 * @return array{generated_at: string, product_count: int, download_url: ?string, json_url: ?string, progress: array, total_products: int, inline_limit: int}
	 */
	private function status_payload(): array {
		return [
			'generated_at'   => (string) get_option( 'blazeaid_feed_generated_at', '' ),
			'product_count'  => (int) get_option( 'blazeaid_feed_product_count', 0 ),
			'download_url'   => file_exists( FeedStorage::csv_path() ) ? FeedStorage::csv_url() : null,
			'json_url'       => file_exists( FeedStorage::json_path() ) ? FeedStorage::json_url() : null,
			'progress'       => ChatGptFeedGenerator::progress(),
			'total_products' => ChatGptFeedGenerator::count_products(),
			'inline_limit'   => ChatGptFeedGenerator::INLINE_LIMIT,
		];
	}

	/**
	 * Seam for tests: whether Action Scheduler's enqueue/lookup functions exist.
	 */
	protected function scheduler_available(): bool {
		return function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_has_scheduled_action' );
	}
}
