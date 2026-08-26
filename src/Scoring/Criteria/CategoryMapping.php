<?php

namespace BlazeAiDiscovery\Scoring\Criteria;

defined( 'ABSPATH' ) || exit;

class CategoryMapping implements CriterionInterface {

	public function max_points(): int {
		return 10;
	}

	public function name(): string {
		return 'Category Mapping';
	}

	public function evaluate( \WC_Product $product ): array {
		$issues = [];
		$score  = 0;

		$terms = wp_get_object_terms( $product->get_id(), 'product_cat', [ 'fields' => 'all' ] );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			$issues[] = [
				'severity' => 'error',
				'message'  => __( 'Product has no category. Assign a specific category to help AI agents classify your product.', 'blaze-ai-discovery-for-woocommerce' ),
			];
			return compact( 'score', 'issues' );
		}

		// Has at least one category.
		$score += 5;

		// Not just "Uncategorized".
		$names     = wp_list_pluck( $terms, 'name' );
		$only_uncat = ( 1 === count( $names ) && 'Uncategorized' === $names[0] );

		if ( $only_uncat ) {
			$score -= 3;
			$issues[] = [
				'severity' => 'warning',
				'message'  => __( 'Product is only in "Uncategorized." Move it to a specific category.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		} else {
			$score += 3;
		}

		// Has a child category (more specific = better).
		$has_child = false;
		foreach ( $terms as $term ) {
			if ( $term->parent > 0 ) {
				$has_child = true;
				break;
			}
		}

		if ( $has_child ) {
			$score += 2;
		} else {
			$issues[] = [
				'severity' => 'info',
				'message'  => __( 'Product is only in a top-level category. Using subcategories improves AI classification accuracy.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return compact( 'score', 'issues' );
	}
}
