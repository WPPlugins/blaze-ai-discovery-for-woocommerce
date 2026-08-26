<?php

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Scoring\ScoreStore;

class ProductDataCompleteness implements CheckInterface {

	public function name(): string {
		return __( 'Product Data Quality', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		$aggregate = ScoreStore::aggregate();

		$products_link = [
			'url'   => admin_url( 'admin.php?page=blazeaid-products' ),
			'label' => __( 'Review product recommendations', 'blaze-ai-discovery-for-woocommerce' ),
		];

		if ( 0 === $aggregate['scored_products'] ) {
			return [
				'status'  => 'warning',
				'message' => sprintf(
					/* translators: %d: product count */
					__( '%d products found but not yet scored.', 'blaze-ai-discovery-for-woocommerce' ),
					$aggregate['total_products']
				),
				'link'    => $products_link,
			];
		}

		$avg = $aggregate['average'];

		if ( $avg >= 70 ) {
			return [
				'status'  => 'pass',
				'message' => sprintf(
					/* translators: 1: average score, 2: scored count, 3: total count */
					__( 'Average AI readiness score: %1$.0f/100 across %2$d of %3$d products. Good baseline.', 'blaze-ai-discovery-for-woocommerce' ),
					$avg,
					$aggregate['scored_products'],
					$aggregate['total_products']
				),
				'link'    => $products_link,
			];
		}

		if ( $avg >= 40 ) {
			return [
				'status'  => 'warning',
				'message' => sprintf(
					/* translators: 1: average score, 2: scored count */
					__( 'Average AI readiness score: %1$.0f/100 across %2$d products.', 'blaze-ai-discovery-for-woocommerce' ),
					$avg,
					$aggregate['scored_products']
				),
				'link'    => $products_link,
			];
		}

		return [
			'status'  => 'fail',
			'message' => sprintf(
				/* translators: 1: average score */
				__( 'Average AI readiness score: %1$.0f/100. Product data needs significant improvement.', 'blaze-ai-discovery-for-woocommerce' ),
				$avg
			),
			'link'    => $products_link,
		];
	}
}
