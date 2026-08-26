<?php
/**
 * Builds enhanced Product schema properties from WooCommerce data.
 *
 * Used by all strategies to get the additional properties we add.
 * Returns only MISSING properties — never overwrites existing values.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Schema\Builders;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Scoring\Criteria\BrandPresence;
use BlazeAiDiscovery\Scoring\Criteria\IdentifierPresence;

class ProductSchemaBuilder {

	/**
	 * Get additional Product properties for a WooCommerce product.
	 *
	 * @param \WC_Product $product  The product.
	 * @param array       $existing Existing schema properties to avoid overwriting.
	 * @return array Properties to merge into the Product schema.
	 */
	public static function build( \WC_Product $product, array $existing = [] ): array {
		$additions = [];

		// Brand.
		if ( empty( $existing['brand'] ) ) {
			$brand = BrandPresence::detect_brand( $product );
			if ( ! empty( $brand ) ) {
				$additions['brand'] = [
					'@type' => 'Brand',
					'name'  => $brand,
				];
			}
		}

		// SKU.
		if ( empty( $existing['sku'] ) ) {
			$sku = $product->get_sku();
			if ( ! empty( $sku ) ) {
				$additions['sku'] = $sku;
			}
		}

		// GTIN.
		if ( empty( $existing['gtin'] ) && empty( $existing['gtin13'] ) && empty( $existing['gtin12'] ) ) {
			$gtin = IdentifierPresence::detect_gtin( $product );
			if ( ! empty( $gtin ) ) {
				$len = strlen( preg_replace( '/\D/', '', $gtin ) );
				if ( 13 === $len ) {
					$additions['gtin13'] = $gtin;
				} elseif ( 12 === $len ) {
					$additions['gtin12'] = $gtin;
				} else {
					$additions['gtin'] = $gtin;
				}
			}
		}

		// MPN.
		if ( empty( $existing['mpn'] ) ) {
			$mpn = get_post_meta( $product->get_id(), '_mpn', true )
				?: get_post_meta( $product->get_id(), 'mpn', true );
			if ( ! empty( $mpn ) ) {
				$additions['mpn'] = (string) $mpn;
			}
		}

		// Multiple images (gallery).
		if ( empty( $existing['image'] ) || ! is_array( $existing['image'] ) ) {
			$images = self::get_all_images( $product );
			if ( count( $images ) > 1 ) {
				$additions['image'] = $images;
			}
		}

		// Weight.
		if ( empty( $existing['weight'] ) ) {
			$weight = $product->get_weight();
			if ( ! empty( $weight ) ) {
				$unit = get_option( 'woocommerce_weight_unit', 'kg' );
				$additions['weight'] = [
					'@type'    => 'QuantitativeValue',
					'value'    => (float) $weight,
					'unitCode' => self::unit_to_code( $unit ),
				];
			}
		}

		// Dimensions.
		if ( empty( $existing['depth'] ) && empty( $existing['width'] ) && empty( $existing['height'] ) ) {
			$dims = self::get_dimensions( $product );
			if ( ! empty( $dims ) ) {
				$additions = array_merge( $additions, $dims );
			}
		}

		// Color, size, material from attributes.
		$attr_props = self::get_attribute_properties( $product, $existing );
		$additions  = array_merge( $additions, $attr_props );

		// itemCondition.
		if ( empty( $existing['offers']['itemCondition'] ) ) {
			$additions['_offer_additions']['itemCondition'] = 'https://schema.org/NewCondition';
		}

		return $additions;
	}

	/**
	 * Get all product images (featured + gallery).
	 *
	 * @return string[] Array of image URLs.
	 */
	public static function get_all_images( \WC_Product $product ): array {
		$images   = [];
		$image_id = $product->get_image_id();

		if ( $image_id ) {
			$url = wp_get_attachment_url( $image_id );
			if ( $url ) {
				$images[] = $url;
			}
		}

		foreach ( $product->get_gallery_image_ids() as $gal_id ) {
			$url = wp_get_attachment_url( $gal_id );
			if ( $url ) {
				$images[] = $url;
			}
		}

		return $images;
	}

	/**
	 * Get dimension properties.
	 */
	private static function get_dimensions( \WC_Product $product ): array {
		$props    = [];
		$dim_unit = get_option( 'woocommerce_dimension_unit', 'cm' );
		$code     = self::unit_to_code( $dim_unit );

		$length = $product->get_length();
		$width  = $product->get_width();
		$height = $product->get_height();

		if ( ! empty( $length ) ) {
			$props['depth'] = [
				'@type'    => 'QuantitativeValue',
				'value'    => (float) $length,
				'unitCode' => $code,
			];
		}

		if ( ! empty( $width ) ) {
			$props['width'] = [
				'@type'    => 'QuantitativeValue',
				'value'    => (float) $width,
				'unitCode' => $code,
			];
		}

		if ( ! empty( $height ) ) {
			$props['height'] = [
				'@type'    => 'QuantitativeValue',
				'value'    => (float) $height,
				'unitCode' => $code,
			];
		}

		return $props;
	}

	/**
	 * Extract color, size, material from WooCommerce attributes.
	 */
	private static function get_attribute_properties( \WC_Product $product, array $existing ): array {
		$props = [];
		$map   = [
			'color'    => [ 'color', 'colour' ],
			'size'     => [ 'size' ],
			'material' => [ 'material', 'fabric' ],
			'pattern'  => [ 'pattern' ],
		];

		$attributes = $product->get_attributes();

		foreach ( $map as $schema_prop => $keywords ) {
			if ( ! empty( $existing[ $schema_prop ] ) ) {
				continue;
			}

			foreach ( $attributes as $attr ) {
				$name = is_object( $attr ) ? strtolower( $attr->get_name() ) : strtolower( (string) $attr );

				foreach ( $keywords as $keyword ) {
					if ( false !== strpos( $name, $keyword ) ) {
						$values = self::get_attribute_values( $attr, $product );
						if ( ! empty( $values ) ) {
							$props[ $schema_prop ] = count( $values ) === 1 ? $values[0] : $values;
						}
						break 2;
					}
				}
			}
		}

		return $props;
	}

	/**
	 * Get attribute values as strings.
	 */
	private static function get_attribute_values( $attr, \WC_Product $product ): array {
		if ( ! is_object( $attr ) || ! method_exists( $attr, 'get_options' ) ) {
			return [];
		}

		$opts = $attr->get_options();
		if ( empty( $opts ) ) {
			return [];
		}

		if ( $attr->is_taxonomy() ) {
			$values = [];
			foreach ( $opts as $term_id ) {
				$term = get_term( $term_id );
				if ( ! is_wp_error( $term ) && $term ) {
					$values[] = $term->name;
				}
			}
			return $values;
		}

		return array_map( 'strval', $opts );
	}

	/**
	 * Convert WooCommerce unit to UN/CEFACT code.
	 */
	private static function unit_to_code( string $unit ): string {
		$codes = [
			'kg'  => 'KGM',
			'g'   => 'GRM',
			'lbs' => 'LBR',
			'oz'  => 'ONZ',
			'cm'  => 'CMT',
			'mm'  => 'MMT',
			'm'   => 'MTR',
			'in'  => 'INH',
			'yd'  => 'YRD',
		];

		return $codes[ $unit ] ?? $unit;
	}
}
