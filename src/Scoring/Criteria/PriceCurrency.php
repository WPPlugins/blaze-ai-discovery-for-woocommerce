<?php

namespace BlazeAiDiscovery\Scoring\Criteria;

defined( 'ABSPATH' ) || exit;

class PriceCurrency implements CriterionInterface {

	public function max_points(): int {
		return 5;
	}

	public function name(): string {
		return 'Price & Currency';
	}

	public function evaluate( \WC_Product $product ): array {
		$issues = [];
		$score  = 0;
		$price  = $product->get_price();

		if ( '' === $price || null === $price ) {
			$issues[] = [
				'severity' => 'error',
				'message'  => __( 'No price set. AI agents cannot recommend products without a price.', 'blaze-ai-discovery-for-woocommerce' ),
			];
			return compact( 'score', 'issues' );
		}

		// Has a price.
		$score += 3;

		// Currency is set (WooCommerce always has one, but check anyway).
		$currency = get_woocommerce_currency();
		if ( ! empty( $currency ) ) {
			$score += 2;
		}

		return compact( 'score', 'issues' );
	}
}
