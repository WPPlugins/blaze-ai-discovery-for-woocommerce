<?php

namespace BlazeAiDiscovery\Scoring\Criteria;

defined( 'ABSPATH' ) || exit;

class TitleQuality implements CriterionInterface {

	public function max_points(): int {
		return 15;
	}

	public function name(): string {
		return 'Title Quality';
	}

	public function evaluate( \WC_Product $product ): array {
		$title  = $product->get_name();
		$issues = [];
		$score  = 0;

		if ( empty( $title ) ) {
			$issues[] = [
				'severity' => 'error',
				'message'  => __( 'Product has no title. Add a descriptive product name.', 'blaze-ai-discovery-for-woocommerce' ),
			];
			return compact( 'score', 'issues' );
		}

		$length = mb_strlen( $title );

		// Length check: 10-80 chars is ideal.
		if ( $length >= 10 && $length <= 80 ) {
			$score += 5;
		} elseif ( $length < 10 ) {
			$issues[] = [
				'severity' => 'warning',
				'message'  => __( 'Title is very short. AI agents prefer descriptive titles with brand and key attributes.', 'blaze-ai-discovery-for-woocommerce' ),
			];
			$score += 2;
		} else {
			$issues[] = [
				'severity' => 'warning',
				'message'  => __( 'Title is very long. Keep titles under 80 characters for best AI readability.', 'blaze-ai-discovery-for-woocommerce' ),
			];
			$score += 3;
		}

		// Contains multiple words (not just "Widget").
		$word_count = str_word_count( $title );
		if ( $word_count >= 3 ) {
			$score += 5;
		} elseif ( $word_count >= 2 ) {
			$score += 3;
			$issues[] = [
				'severity' => 'info',
				'message'  => __( 'Consider a more descriptive title. Include brand, color, or key feature.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		} else {
			$issues[] = [
				'severity' => 'warning',
				'message'  => __( 'Single-word titles are hard for AI agents to match. Add brand or descriptive words.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		// Not keyword-stuffed (no excessive commas, pipes, or repeated words).
		$separator_count = preg_match_all( '/[|,\-–—]/', $title );
		if ( $separator_count <= 1 ) {
			$score += 5;
		} elseif ( $separator_count <= 3 ) {
			$score += 3;
			$issues[] = [
				'severity' => 'info',
				'message'  => __( 'Title uses multiple separators. Natural language titles perform better with AI agents.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		} else {
			$issues[] = [
				'severity' => 'warning',
				'message'  => __( 'Title appears keyword-stuffed. Use a natural, descriptive title instead.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return compact( 'score', 'issues' );
	}
}
