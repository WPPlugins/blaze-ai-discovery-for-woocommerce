<?php
/**
 * Validates product feed entries against ChatGPT merchant requirements.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Feed;

defined( 'ABSPATH' ) || exit;

class FeedValidator {

	private const REQUIRED_FIELDS = [
		'item_id',
		'title',
		'description',
		'url',
		'image_url',
		'price',
		'availability',
		'brand',
		'target_countries',
		'is_eligible_search',
		'is_eligible_checkout',
	];

	/**
	 * Validate a feed and return issues.
	 *
	 * @param array[] $feed Array of feed entries.
	 * @return array{valid: int, invalid: int, issues: array}
	 */
	public static function validate( array $feed ): array {
		$valid   = 0;
		$invalid = 0;
		$issues  = [];

		foreach ( $feed as $entry ) {
			$entry_issues = self::validate_entry( $entry );

			if ( empty( $entry_issues ) ) {
				$valid++;
			} else {
				$invalid++;
				$issues[] = [
					'product_id' => $entry['item_id'] ?? 'unknown',
					'title'      => $entry['title'] ?? 'Unknown',
					'issues'     => $entry_issues,
				];
			}
		}

		return [
			'valid'   => $valid,
			'invalid' => $invalid,
			'issues'  => $issues,
		];
	}

	/**
	 * Validate a single entry.
	 *
	 * @param array $entry Feed entry.
	 * @return string[] Array of issue descriptions.
	 */
	private static function validate_entry( array $entry ): array {
		$issues = [];

		foreach ( self::REQUIRED_FIELDS as $field ) {
			if ( empty( $entry[ $field ] ) ) {
				$issues[] = sprintf(
					/* translators: %s: field name */
					__( 'Missing required field: %s', 'blaze-ai-discovery-for-woocommerce' ),
					$field
				);
			}
		}

		if ( ! empty( $entry['title'] ) && mb_strlen( $entry['title'] ) < 5 ) {
			$issues[] = __( 'Title is too short (minimum 5 characters).', 'blaze-ai-discovery-for-woocommerce' );
		}

		if ( ! empty( $entry['description'] ) && mb_strlen( $entry['description'] ) < 20 ) {
			$issues[] = __( 'Description is too short. Add more detail for better AI recommendations.', 'blaze-ai-discovery-for-woocommerce' );
		}

		if ( isset( $entry['price'] ) && (float) $entry['price'] <= 0 ) {
			$issues[] = __( 'Price must be greater than 0.', 'blaze-ai-discovery-for-woocommerce' );
		}

		if ( isset( $entry['is_eligible_search'] ) && 'true' !== $entry['is_eligible_search'] ) {
			$issues[] = __( 'is_eligible_search is false — this product will not appear in ChatGPT search.', 'blaze-ai-discovery-for-woocommerce' );
		}

		return $issues;
	}
}
