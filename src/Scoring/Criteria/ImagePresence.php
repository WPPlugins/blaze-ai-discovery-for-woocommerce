<?php

namespace BlazeAiDiscovery\Scoring\Criteria;

defined( 'ABSPATH' ) || exit;

class ImagePresence implements CriterionInterface {

	public function max_points(): int {
		return 10;
	}

	public function name(): string {
		return 'Product Images';
	}

	public function evaluate( \WC_Product $product ): array {
		$issues = [];
		$score  = 0;

		$image_id    = $product->get_image_id();
		$gallery_ids = $product->get_gallery_image_ids();

		if ( empty( $image_id ) ) {
			$issues[] = [
				'severity' => 'error',
				'message'  => __( 'No product image set. AI agents require at least one product image.', 'blaze-ai-discovery-for-woocommerce' ),
			];
			return compact( 'score', 'issues' );
		}

		// Has featured image.
		$score += 5;

		// Image is accessible (not a broken link).
		$image_url = wp_get_attachment_url( $image_id );
		if ( ! empty( $image_url ) ) {
			$score += 2;
		} else {
			$issues[] = [
				'severity' => 'warning',
				'message'  => __( 'Featured image URL could not be resolved. Ensure the image file exists.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		// Has gallery images (multiple angles).
		if ( count( $gallery_ids ) >= 2 ) {
			$score += 3;
		} elseif ( count( $gallery_ids ) >= 1 ) {
			$score += 1;
			$issues[] = [
				'severity' => 'info',
				'message'  => __( 'Add more product images. Multiple images help AI agents show your product from different angles.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		} else {
			$issues[] = [
				'severity' => 'warning',
				'message'  => __( 'Only one product image. Add gallery images showing different angles, details, or use cases.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return compact( 'score', 'issues' );
	}
}
