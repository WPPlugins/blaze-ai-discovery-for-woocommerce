<?php
/**
 * Interface for individual scoring criteria.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Scoring\Criteria;

defined( 'ABSPATH' ) || exit;

interface CriterionInterface {

	/**
	 * Maximum points this criterion can award.
	 */
	public function max_points(): int;

	/**
	 * Evaluate a WooCommerce product.
	 *
	 * @param \WC_Product $product The product to evaluate.
	 * @return array{score: int, issues: array} Score (0 to max_points) and issue descriptions.
	 */
	public function evaluate( \WC_Product $product ): array;

	/**
	 * Human-readable name for this criterion.
	 */
	public function name(): string;
}
