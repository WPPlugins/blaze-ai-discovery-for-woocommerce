<?php

namespace BlazeAiDiscovery\Scoring\Criteria;

defined( 'ABSPATH' ) || exit;

class PolicyPresence implements CriterionInterface {

	public function max_points(): int {
		return 5;
	}

	public function name(): string {
		return 'Shipping & Returns Policy';
	}

	public function evaluate( \WC_Product $product ): array {
		$issues = [];
		$score  = 0;

		// Check shipping: product needs a shipping class or shipping zones exist.
		$has_shipping = ! $product->is_virtual();
		if ( $has_shipping ) {
			$shipping_class = $product->get_shipping_class();
			$zones          = \WC_Shipping_Zones::get_zones();

			if ( ! empty( $zones ) ) {
				$score += 2;
			} else {
				$issues[] = [
					'severity' => 'info',
					'message'  => __( 'No shipping zones configured. Set up shipping zones so AI agents can show delivery information.', 'blaze-ai-discovery-for-woocommerce' ),
				];
			}
		} else {
			// Virtual products get partial credit.
			++$score;
		}

		// Check returns policy (stored in our plugin settings or WooCommerce pages).
		$return_policy    = get_option( 'blazeaid_return_policy', [] );
		$has_return_page  = ! empty( get_option( 'woocommerce_refund_returns_page_id', '' ) );
		$has_return_config = ! empty( $return_policy );

		if ( $has_return_config || $has_return_page ) {
			$score += 3;
		} else {
			$issues[] = [
				'severity' => 'warning',
				'message'  => __( 'No return policy configured. AI agents prefer products with clear return policies. Set a Refund and Returns Policy page under WooCommerce > Settings > Advanced.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return compact( 'score', 'issues' );
	}
}
