<?php

namespace BlazeAiDiscovery\Scoring\Criteria;

defined( 'ABSPATH' ) || exit;

class RatingPresence implements CriterionInterface {

	public function max_points(): int {
		return 5;
	}

	public function name(): string {
		return 'Ratings & Reviews';
	}

	public function evaluate( \WC_Product $product ): array {
		$issues       = [];
		$score        = 0;
		$review_count = (int) $product->get_review_count();
		$avg_rating   = (float) $product->get_average_rating();

		if ( $review_count > 0 && $avg_rating > 0 ) {
			$score += 3;

			if ( $review_count >= 5 ) {
				$score += 2;
			} else {
				$issues[] = [
					'severity' => 'info',
					'message'  => sprintf(
						/* translators: %d: review count */
						__( 'Product has %d review(s). More reviews increase AI confidence in recommending your product.', 'blaze-ai-discovery-for-woocommerce' ),
						$review_count
					),
				];
			}
		} else {
			$issues[] = [
				'severity' => 'info',
				'message'  => __( 'No reviews yet. Products with reviews and ratings are more likely to be recommended by AI agents.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return compact( 'score', 'issues' );
	}
}
