<?php

namespace BlazeAiDiscovery\Scoring\Criteria;

defined( 'ABSPATH' ) || exit;

class DescriptionQuality implements CriterionInterface {

	public function max_points(): int {
		return 15;
	}

	public function name(): string {
		return 'Description Quality';
	}

	public function evaluate( \WC_Product $product ): array {
		$desc        = $product->get_description();
		$short_desc  = $product->get_short_description();
		$best        = mb_strlen( $desc ) > mb_strlen( $short_desc ) ? $desc : $short_desc;
		$plain       = wp_strip_all_tags( $best );
		$word_count  = str_word_count( $plain );
		$issues      = [];
		$score       = 0;

		if ( empty( $plain ) ) {
			$issues[] = [
				'severity' => 'error',
				'message'  => __( 'Product has no description. Add at least 50 words describing features, materials, and use cases.', 'blaze-ai-discovery-for-woocommerce' ),
			];
			return compact( 'score', 'issues' );
		}

		// Word count scoring.
		if ( $word_count >= 100 ) {
			$score += 8;
		} elseif ( $word_count >= 50 ) {
			$score += 6;
		} elseif ( $word_count >= 25 ) {
			$score += 3;
			$issues[] = [
				'severity' => 'warning',
				'message'  => sprintf(
					/* translators: %d: word count */
					__( 'Description is %d words. Aim for at least 50 words with key attributes and use cases.', 'blaze-ai-discovery-for-woocommerce' ),
					$word_count
				),
			];
		} else {
			$score += 1;
			$issues[] = [
				'severity' => 'error',
				'message'  => sprintf(
					/* translators: %d: word count */
					__( 'Description is only %d words. AI agents need detailed descriptions to recommend products confidently.', 'blaze-ai-discovery-for-woocommerce' ),
					$word_count
				),
			];
		}

		// Has both long and short description.
		if ( ! empty( $desc ) && ! empty( $short_desc ) ) {
			$score += 4;
		} elseif ( ! empty( $desc ) || ! empty( $short_desc ) ) {
			$score += 2;
			$issues[] = [
				'severity' => 'info',
				'message'  => __( 'Add both a short description (summary) and full description (details) for best AI coverage.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		// Has structured content (paragraphs, lists).
		$has_structure = preg_match( '/<(ul|ol|li|h[2-6]|p)[\s>]/i', $best );
		if ( $has_structure ) {
			$score += 3;
		} else {
			$issues[] = [
				'severity' => 'info',
				'message'  => __( 'Use headings, lists, or paragraphs to structure the description. Structured content is easier for AI agents to parse.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return compact( 'score', 'issues' );
	}
}
