<?php
/**
 * Formats feed entries for the OpenAI product feed spec (CSV).
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Feed;

defined( 'ABSPATH' ) || exit;

class FeedFormatter {

	public const COLUMNS = [
		'item_id',
		'title',
		'description',
		'url',
		'image_url',
		'price',
		'availability',
		'brand',
		'product_category',
		'gtin',
		'mpn',
		'condition',
		'is_eligible_search',
		'is_eligible_checkout',
		'target_countries',
		'store_country',
		'group_id',
		'listing_has_variations',
		'variant_dict',
		'is_digital',
	];

	public static function price( float $amount, string $currency ): string {
		return number_format( $amount, 2, '.', '' ) . ' ' . strtoupper( $currency );
	}

	public static function bool( bool $value ): string {
		return $value ? 'true' : 'false';
	}

	/**
	 * Plain text for a feed cell: strip tags, decode entities, collapse whitespace.
	 */
	public static function text( string $value ): string {
		$value = wp_strip_all_tags( $value );
		$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $value ) );
	}

	/**
	 * @param array[] $feed Entries keyed by COLUMNS names.
	 */
	public static function to_csv( array $feed ): string {
		$out = self::csv_header();
		foreach ( $feed as $entry ) {
			$out .= self::csv_row( $entry );
		}
		return $out;
	}

	/**
	 * The CSV header line.
	 */
	public static function csv_header(): string {
		return self::row( self::COLUMNS );
	}

	/**
	 * One CSV line for an entry keyed by COLUMNS names (missing keys become empty cells).
	 */
	public static function csv_row( array $entry ): string {
		$cells = [];
		foreach ( self::COLUMNS as $column ) {
			$cells[] = isset( $entry[ $column ] ) ? (string) $entry[ $column ] : '';
		}
		return self::row( $cells );
	}

	/**
	 * RFC 4180 row: quote any cell containing comma, quote, CR or LF.
	 *
	 * @param string[] $cells
	 */
	private static function row( array $cells ): string {
		$quoted = array_map(
			static function ( string $cell ): string {
				if ( '' === $cell || false === strpbrk( $cell, ",\"\r\n" ) ) {
					return $cell;
				}
				return '"' . str_replace( '"', '""', $cell ) . '"';
			},
			$cells
		);
		return implode( ',', $quoted ) . "\n";
	}
}
