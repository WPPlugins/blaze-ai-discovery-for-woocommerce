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

	/** Both eligibility flags are validated the same way. */
	private const ELIGIBILITY_FLAGS = [ 'is_eligible_search', 'is_eligible_checkout' ];

	/** Rows listed under "issues"; counts keep going past this. */
	public const MAX_LISTED_ISSUES = 500;

	/**
	 * Validate a feed and return issues.
	 *
	 * @param array[] $feed Array of feed entries.
	 * @return array{valid: int, invalid: int, ineligible: int, issues: array, checked: int, truncated: bool}
	 */
	public static function validate( array $feed ): array {
		$result = self::empty_result();
		foreach ( $feed as $entry ) {
			self::tally( (array) $entry, $result );
		}
		return $result;
	}

	/**
	 * Validate the written CSV feed line by line, up to $limit rows, so a
	 * large catalogue is never loaded into memory to validate it.
	 *
	 * @param string $path  CSV file path.
	 * @param int    $limit Rows to check; the result says whether it stopped early.
	 * @return array{valid: int, invalid: int, ineligible: int, issues: array, checked: int, truncated: bool}
	 */
	public static function validate_file( string $path, int $limit = 2000 ): array {
		$result = self::empty_result();

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- line-by-line read; WP_Filesystem has no streaming read.
		$handle = is_readable( $path ) ? fopen( $path, 'rb' ) : false;
		if ( false === $handle ) {
			$result['error'] = __( 'The feed file could not be read.', 'blaze-ai-discovery-for-woocommerce' );
			return $result;
		}

		// Explicit escape '' (no escape character): FeedFormatter writes RFC
		// 4180 rows that double quotes and never backslash-escape, so a
		// literal backslash before a quote must stay literal; and PHP 8.4
		// deprecates relying on the default (one notice per row otherwise).
		$header = fgetcsv( $handle, null, ',', '"', '' );
		if ( ! is_array( $header ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$result['error'] = __( 'The feed file has no header row.', 'blaze-ai-discovery-for-woocommerce' );
			return $result;
		}

		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		while ( false !== ( $row = fgetcsv( $handle, null, ',', '"', '' ) ) ) {
			if ( [ null ] === $row ) {
				continue; // Blank line.
			}
			if ( $result['checked'] >= $limit ) {
				$result['truncated'] = true;
				break;
			}
			$entry = [];
			foreach ( $header as $i => $column ) {
				$entry[ (string) $column ] = $row[ $i ] ?? '';
			}
			self::tally( $entry, $result );
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return $result;
	}

	/**
	 * @return array{valid: int, invalid: int, ineligible: int, issues: array, checked: int, truncated: bool}
	 */
	public static function empty_result(): array {
		return [
			'valid'      => 0,
			'invalid'    => 0,
			'ineligible' => 0,
			'issues'     => [],
			'checked'    => 0,
			'truncated'  => false,
		];
	}

	/**
	 * Count one entry. Hard issues make it invalid; a false search flag is
	 * counted separately (the product is fine, it just will not be surfaced
	 * right now — out of stock, not purchasable) and listed with the reason.
	 */
	private static function tally( array $entry, array &$result ): void {
		$issues   = self::validate_entry( $entry );
		$eligible = 'true' === ( $entry['is_eligible_search'] ?? '' );

		$result['checked']++;
		if ( empty( $issues ) ) {
			$result['valid']++;
		} else {
			$result['invalid']++;
		}
		if ( ! $eligible ) {
			$result['ineligible']++;
			$issues[] = __( 'is_eligible_search is false (out of stock, not purchasable or hidden from the catalogue) — this product will not appear in ChatGPT search until that changes.', 'blaze-ai-discovery-for-woocommerce' );
		}

		if ( ! empty( $issues ) && count( $result['issues'] ) < self::MAX_LISTED_ISSUES ) {
			$result['issues'][] = [
				'product_id' => $entry['item_id'] ?? 'unknown',
				'title'      => $entry['title'] ?? 'Unknown',
				'issues'     => $issues,
				'eligible'   => $eligible,
			];
		}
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
			if ( ! isset( $entry[ $field ] ) || '' === (string) $entry[ $field ] ) {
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

		foreach ( self::ELIGIBILITY_FLAGS as $flag ) {
			if ( isset( $entry[ $flag ] ) && '' !== $entry[ $flag ] && ! in_array( $entry[ $flag ], [ 'true', 'false' ], true ) ) {
				$issues[] = sprintf(
					/* translators: %s: field name */
					__( '%s must be "true" or "false".', 'blaze-ai-discovery-for-woocommerce' ),
					$flag
				);
			}
		}

		return $issues;
	}
}
