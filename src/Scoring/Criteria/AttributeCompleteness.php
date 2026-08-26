<?php

namespace BlazeAiDiscovery\Scoring\Criteria;

defined( 'ABSPATH' ) || exit;

class AttributeCompleteness implements CriterionInterface {

	public function max_points(): int {
		return 15;
	}

	public function name(): string {
		return 'Product Attributes';
	}

	public function evaluate( \WC_Product $product ): array {
		$issues     = [];
		$score      = 0;
		$attributes = $product->get_attributes();
		$attr_count = count( $attributes );

		if ( 0 === $attr_count ) {
			$issues[] = [
				'severity' => 'warning',
				'message'  => __( 'No product attributes set. Add key attributes like color, size, material, or weight to help AI agents match your product to specific queries.', 'blaze-ai-discovery-for-woocommerce' ),
			];
			return compact( 'score', 'issues' );
		}

		// Has at least one attribute.
		$score += 5;

		// Has multiple attributes.
		if ( $attr_count >= 3 ) {
			$score += 5;
		} elseif ( $attr_count >= 2 ) {
			$score += 3;
			$issues[] = [
				'severity' => 'info',
				'message'  => __( 'Add more product attributes. The more specific attributes (color, size, material), the better AI agents can match queries.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		// Check for key attribute types.
		$has_key_attr = false;
		$key_names    = [ 'color', 'colour', 'size', 'material', 'weight', 'dimension', 'style', 'pattern', 'finish' ];

		foreach ( $attributes as $attr ) {
			$name = is_object( $attr ) ? strtolower( $attr->get_name() ) : strtolower( (string) $attr );
			foreach ( $key_names as $key ) {
				if ( false !== strpos( $name, $key ) ) {
					$has_key_attr = true;
					break 2;
				}
			}
		}

		if ( $has_key_attr ) {
			$score += 5;
		} else {
			$issues[] = [
				'severity' => 'info',
				'message'  => __( 'None of your attributes match common AI-relevant types (color, size, material). Consider adding these if applicable.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		// Check dimensions and weight (WooCommerce native fields, not attributes).
		$has_dimensions = ! empty( $product->get_length() ) || ! empty( $product->get_width() ) || ! empty( $product->get_height() );
		$has_weight     = ! empty( $product->get_weight() );

		if ( ! $has_dimensions && ! $has_weight ) {
			$issues[] = [
				'severity' => 'info',
				'message'  => __( 'No weight or dimensions set. Physical product specs help AI agents provide accurate recommendations.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return compact( 'score', 'issues' );
	}
}
