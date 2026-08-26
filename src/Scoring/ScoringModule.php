<?php
/**
 * Scoring feature module — product AI-readiness scoring.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Scoring;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

class ScoringModule implements ModuleInterface {

	private Container $container;
	private BatchScorer $batch_scorer;

	public function __construct( Container $container ) {
		$this->container    = $container;
		$this->batch_scorer = new BatchScorer();
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		$this->batch_scorer->register();

		// Auto-recalculate on product save.
		add_action( 'save_post_product', [ $this, 'on_product_save' ], 20, 1 );

		// REST endpoints.
		$controller = new \BlazeAiDiscovery\Rest\ScoringController( $this->batch_scorer );
		$controller->register();
	}

	public function boot(): void {
		// Nothing to boot.
	}

	/**
	 * Re-score a single product when saved.
	 *
	 * @param int $post_id The product post ID.
	 */
	public function on_product_save( int $post_id ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}

		$scorer = new ProductScorer();
		$result = $scorer->score( $product );
		ScoreStore::save( $post_id, $result );
	}
}
