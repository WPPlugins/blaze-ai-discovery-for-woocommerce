<?php
/**
 * Calculates per-product AI-readiness score (0-100).
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Scoring;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Scoring\Criteria\CriterionInterface;

class ProductScorer {

	/** @var CriterionInterface[] */
	private array $criteria;

	public function __construct() {
		$this->criteria = [
			'title'       => new Criteria\TitleQuality(),
			'description' => new Criteria\DescriptionQuality(),
			'image'       => new Criteria\ImagePresence(),
			'brand'       => new Criteria\BrandPresence(),
			'category'    => new Criteria\CategoryMapping(),
			'attributes'  => new Criteria\AttributeCompleteness(),
			'price'       => new Criteria\PriceCurrency(),
			'identifier'  => new Criteria\IdentifierPresence(),
			'rating'      => new Criteria\RatingPresence(),
			'policy'      => new Criteria\PolicyPresence(),
		];
	}

	/**
	 * Score a single product.
	 *
	 * @param \WC_Product $product The product.
	 * @return array{total_score: int, scores: array, issues: array}
	 */
	public function score( \WC_Product $product ): array {
		$scores     = [];
		$all_issues = [];
		$total      = 0;

		foreach ( $this->criteria as $key => $criterion ) {
			$result          = $criterion->evaluate( $product );
			$scores[ $key ]  = min( $result['score'], $criterion->max_points() );
			$total          += $scores[ $key ];

			foreach ( $result['issues'] as $issue ) {
				$issue['criterion'] = $key;
				$issue['name']      = $criterion->name();
				$all_issues[]       = $issue;
			}
		}

		return [
			'total_score' => min( $total, 100 ),
			'scores'      => $scores,
			'issues'      => $all_issues,
		];
	}

	/**
	 * @return CriterionInterface[]
	 */
	public function get_criteria(): array {
		return $this->criteria;
	}
}
