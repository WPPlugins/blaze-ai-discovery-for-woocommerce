<?php
/**
 * Database read/write for product scores.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Scoring;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Database\Tables;

class ScoreStore {

	/**
	 * Save a product's score to the database.
	 *
	 * @param int   $product_id The product ID.
	 * @param array $result     Result from ProductScorer::score().
	 */
	public static function save( int $product_id, array $result ): void {
		global $wpdb;

		$scores = $result['scores'];
		$table  = Tables::scores();

		$wpdb->replace(
			$table,
			[
				'product_id'       => $product_id,
				'total_score'      => $result['total_score'],
				'title_score'      => $scores['title'] ?? 0,
				'description_score' => $scores['description'] ?? 0,
				'image_score'      => $scores['image'] ?? 0,
				'brand_score'      => $scores['brand'] ?? 0,
				'category_score'   => $scores['category'] ?? 0,
				'attributes_score' => $scores['attributes'] ?? 0,
				'price_score'      => $scores['price'] ?? 0,
				'identifier_score' => $scores['identifier'] ?? 0,
				'rating_score'     => $scores['rating'] ?? 0,
				'policy_score'     => $scores['policy'] ?? 0,
				'issues'           => wp_json_encode( $result['issues'] ),
				'calculated_at'    => current_time( 'mysql', true ),
			],
			[ '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s' ]
		);
	}

	/**
	 * Get a product's score.
	 *
	 * @param int $product_id The product ID.
	 * @return object|null Score row or null.
	 */
	public static function get( int $product_id ): ?object {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE product_id = %d", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder
				Tables::scores(),
				$product_id
			)
		);
	}

	/**
	 * Get store-wide aggregate score.
	 *
	 * @return array{average: float, total_products: int, scored_products: int}
	 */
	public static function aggregate(): array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT AVG(total_score) as average, COUNT(*) as scored FROM %i',
				Tables::scores()
			)
		);

		$total = (int) wp_count_posts( 'product' )->publish;

		return [
			'average'          => round( (float) ( $row->average ?? 0 ), 1 ),
			'total_products'   => $total,
			'scored_products'  => (int) ( $row->scored ?? 0 ),
		];
	}

	/**
	 * Get paginated, sortable product scores.
	 *
	 * @param array $args Query args: page, per_page, orderby, order, min_score, max_score.
	 * @return array{items: array, total: int}
	 */
	public static function query( array $args = [] ): array {
		global $wpdb;

		$defaults = [
			'page'      => 1,
			'per_page'  => 25,
			'orderby'   => 'total_score',
			'order'     => 'ASC',
			'min_score' => null,
			'max_score' => null,
		];

		$args = wp_parse_args( $args, $defaults );

		$allowed_orderby = [ 'total_score', 'product_id', 'calculated_at' ];
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'total_score';
		$order           = 'DESC' === strtoupper( $args['order'] ) ? 'DESC' : 'ASC';
		$per_page        = min( max( (int) $args['per_page'], 1 ), 100 );
		$offset          = ( max( (int) $args['page'], 1 ) - 1 ) * $per_page;

		// Build query with all values going through prepare().
		if ( null !== $args['min_score'] && null !== $args['max_score'] ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE total_score >= %d AND total_score <= %d",
				Tables::scores(),
				(int) $args['min_score'],
				(int) $args['max_score']
			) );
			$items = $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM %i WHERE total_score >= %d AND total_score <= %d ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $orderby and $order are validated against the $allowed_orderby whitelist and ASC/DESC above; not user SQL and not placeholder-bindable as identifiers.
				Tables::scores(),
				(int) $args['min_score'],
				(int) $args['max_score'],
				$per_page,
				$offset
			) );
		} elseif ( null !== $args['min_score'] ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE total_score >= %d',
				Tables::scores(),
				(int) $args['min_score']
			) );
			$items = $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM %i WHERE total_score >= %d ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $orderby and $order are validated against the $allowed_orderby whitelist and ASC/DESC above; not user SQL and not placeholder-bindable as identifiers.
				Tables::scores(),
				(int) $args['min_score'],
				$per_page,
				$offset
			) );
		} elseif ( null !== $args['max_score'] ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE total_score <= %d',
				Tables::scores(),
				(int) $args['max_score']
			) );
			$items = $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM %i WHERE total_score <= %d ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $orderby and $order are validated against the $allowed_orderby whitelist and ASC/DESC above; not user SQL and not placeholder-bindable as identifiers.
				Tables::scores(),
				(int) $args['max_score'],
				$per_page,
				$offset
			) );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare(
				'SELECT COUNT(*) FROM %i',
				Tables::scores()
			) );
			$items = $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM %i ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $orderby and $order are validated against the $allowed_orderby whitelist and ASC/DESC above; not user SQL and not placeholder-bindable as identifiers.
				Tables::scores(),
				$per_page,
				$offset
			) );
		}

		return [
			'items' => $items ?: [],
			'total' => $total,
		];
	}
}
