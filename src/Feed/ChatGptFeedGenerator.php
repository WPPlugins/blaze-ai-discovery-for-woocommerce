<?php
/**
 * Generates a product feed compatible with OpenAI's ChatGPT merchant spec.
 *
 * Required fields per the OpenAI product feed spec: item_id, title,
 * description, url, image_url, price, availability, brand,
 * target_countries, is_eligible_search, is_eligible_checkout.
 *
 * The catalogue is walked in pages of PAGE_SIZE product IDs, each page is
 * hydrated, streamed to the feed files and released from the object cache
 * before the next, so a 5,000-product store generates at the 128M PHP
 * default. Progress is recorded per page for the admin UI.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Feed;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Scoring\Criteria\BrandPresence;

class ChatGptFeedGenerator {

	/** Product IDs fetched and hydrated per page. */
	public const PAGE_SIZE = 200;

	/** Catalogue size up to which POST /feed/generate may run on the request thread. */
	public const INLINE_LIMIT = 500;

	public const PROGRESS_OPTION = 'blazeaid_feed_progress';

	/** Transient held while a run is in progress; refreshed per page. */
	public const LOCK_TRANSIENT = 'blazeaid_feed_lock';

	private const LOCK_TTL = 600;

	/** Seconds a run may take; raised where the host allows it. */
	private const TIME_LIMIT = 600;

	/**
	 * Published parent products — the progress denominator and the size
	 * check for the inline path. Cheap: a post-status count, no hydration.
	 */
	public static function count_products(): int {
		$counts = wp_count_posts( 'product' );
		return (int) ( $counts->publish ?? 0 );
	}

	/**
	 * Generate the feed as an array of product objects. Holds every entry
	 * in memory — only for small catalogues and tests; generate_file()
	 * streams instead.
	 *
	 * @return array[] Array of product feed entries.
	 */
	public static function generate(): array {
		$feed = [];
		self::each_entry(
			static function ( array $entry ) use ( &$feed ): void {
				$feed[] = $entry;
			}
		);
		return $feed;
	}

	/**
	 * Walk the catalogue page by page and hand every feed entry to $sink.
	 *
	 * @param callable $sink    Receives one entry array at a time.
	 * @param callable $on_page Optional; receives ( int $products_done, int $products_total ) after each page.
	 * @return int Entries emitted.
	 */
	public static function each_entry( callable $sink, ?callable $on_page = null ): int {
		$total   = self::count_products();
		$page    = 1;
		$done    = 0;
		$entries = 0;

		do {
			$ids = wc_get_products(
				[
					'status'  => 'publish',
					'type'    => [ 'simple', 'external', 'variable' ],
					'limit'   => self::PAGE_SIZE,
					'page'    => $page,
					'orderby' => 'ID',
					'order'   => 'ASC',
					'return'  => 'ids',
				]
			);
			$ids     = is_array( $ids ) ? array_map( 'intval', $ids ) : [];
			$fetched = count( $ids );
			$touched = $ids;

			foreach ( $ids as $id ) {
				$product = wc_get_product( $id );
				if ( $product ) {
					$entries += self::emit_product( $product, $sink, $touched );
				}
				$done++;
			}

			if ( $on_page ) {
				$on_page( $done, max( $total, $done ) );
			}
			self::release_page_cache( $touched );
			$page++;
		} while ( self::PAGE_SIZE === $fetched );

		return $entries;
	}

	/**
	 * Emit the entries for one parent product (each published, purchasable
	 * variation for variable products).
	 *
	 * @param \WC_Product $product Parent product.
	 * @param callable    $sink    Entry receiver.
	 * @param int[]       $touched Product IDs loaded during this page (variations are appended).
	 * @return int Entries emitted.
	 */
	private static function emit_product( \WC_Product $product, callable $sink, array &$touched ): int {
		if ( ! $product->is_type( 'variable' ) ) {
			$entry = self::build_entry( $product );
			if ( $entry ) {
				$sink( $entry );
				return 1;
			}
			return 0;
		}

		$emitted = 0;
		foreach ( $product->get_children() as $var_id ) {
			$var_id    = (int) $var_id;
			$touched[] = $var_id;
			$variation = wc_get_product( $var_id );
			if ( $variation && $variation->is_purchasable() && 'publish' === $variation->get_status() ) {
				$entry = self::build_entry( $variation, $product );
				if ( $entry ) {
					$sink( $entry );
					$emitted++;
				}
			}
		}
		return $emitted;
	}

	/**
	 * Drop what this page loaded from the in-request object cache. Every
	 * product hydration pumps posts, post meta and terms into the runtime
	 * cache; without this a 5,000-product walk exhausts 128M. The runtime
	 * flush leaves a persistent object cache (Redis, Memcached) untouched;
	 * drop-ins without flush_runtime fall back to per-post deletes.
	 *
	 * @param int[] $ids Product and variation IDs loaded during the page.
	 */
	private static function release_page_cache( array $ids ): void {
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) && function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
			return;
		}
		if ( ! function_exists( 'wp_cache_delete' ) ) {
			return;
		}
		foreach ( array_unique( $ids ) as $id ) {
			wp_cache_delete( $id, 'posts' );
			wp_cache_delete( $id, 'post_meta' );
		}
	}

	/**
	 * Build a single feed entry.
	 *
	 * @param \WC_Product      $product The product or variation.
	 * @param \WC_Product|null $parent  Parent product for variations.
	 * @return array|null Feed entry or null if invalid.
	 */
	private static function build_entry( \WC_Product $product, ?\WC_Product $parent = null ): ?array {
		$source = $parent ?: $product;
		if ( 'hidden' === $source->get_catalog_visibility() || '' !== (string) get_post_field( 'post_password', $source->get_id() ) ) {
			return null;
		}

		$price = $product->get_price();
		if ( '' === $price || null === $price ) {
			return null;
		}

		$image_id  = $product->get_image_id() ?: ( $parent ? $parent->get_image_id() : 0 );
		$image_url = $image_id ? wp_get_attachment_url( $image_id ) : '';

		if ( empty( $image_url ) ) {
			return null;
		}

		$desc  = wp_strip_all_tags( $source->get_short_description() ?: $source->get_description() );
		$brand = BrandPresence::detect_brand( $source );

		if ( '' === trim( (string) $brand ) ) {
			/**
			 * Filter the brand used when a product has none. Defaults to the site name,
			 * since single-brand stores are their own brand.
			 *
			 * @param string      $brand   Fallback brand.
			 * @param \WC_Product $product The product.
			 */
			$brand = apply_filters( 'blazeaid_feed_default_brand', get_bloginfo( 'name' ), $product );
		}

		$cats = wp_get_object_terms( $source->get_id(), 'product_cat', [ 'fields' => 'names' ] );

		$is_variation = null !== $parent;
		$gtin         = method_exists( $product, 'get_global_unique_id' ) ? (string) $product->get_global_unique_id() : '';
		$categories   = ( ! is_wp_error( $cats ) && ! empty( $cats ) ) ? implode( ' > ', array_map( [ FeedFormatter::class, 'text' ], $cats ) ) : '';

		$variant_dict = '';
		if ( $is_variation && method_exists( $product, 'get_attributes' ) ) {
			$attrs = [];
			foreach ( $product->get_attributes() as $name => $value ) {
				if ( '' !== (string) $value ) {
					$label           = FeedFormatter::text( wc_attribute_label( str_replace( 'attribute_', '', $name ) ) );
					$attrs[ $label ] = FeedFormatter::text( (string) $value );
				}
			}
			$variant_dict = ! empty( $attrs ) ? wp_json_encode( $attrs ) : '';
		}

		$entry = [
			'item_id'                => (string) $product->get_id(),
			'title'                  => mb_substr( FeedFormatter::text( $product->get_name() ), 0, 150 ),
			'description'            => mb_substr( FeedFormatter::text( $desc ), 0, 5000 ),
			'url'                    => get_permalink( $source->get_id() ),
			'image_url'              => $image_url,
			'price'                  => FeedFormatter::price( (float) $price, get_woocommerce_currency() ),
			'availability'           => self::availability( $product ),
			'brand'                  => mb_substr( FeedFormatter::text( (string) $brand ), 0, 70 ),
			'product_category'       => $categories,
			'gtin'                   => preg_replace( '/\D/', '', $gtin ),
			'mpn'                    => mb_substr( (string) $product->get_sku(), 0, 70 ),
			'condition'              => 'new',
			'is_eligible_search'     => FeedFormatter::bool( self::is_eligible_search( $product, $source ) ),
			// Checkout eligibility stays false at launch: instant checkout needs the merchant programme's checkout integration.
			'is_eligible_checkout'   => FeedFormatter::bool( false ),
			'target_countries'       => implode( ',', TargetCountries::list() ),
			'store_country'          => TargetCountries::base_country(),
			'group_id'               => $is_variation ? (string) $parent->get_id() : '',
			'listing_has_variations' => FeedFormatter::bool( $is_variation ),
			'variant_dict'           => $variant_dict,
			'is_digital'             => FeedFormatter::bool( $product->is_virtual() || $product->is_downloadable() ),
		];

		/**
		 * Filter a single feed entry before output.
		 *
		 * @param array       $entry   Entry keyed by FeedFormatter::COLUMNS.
		 * @param \WC_Product $product Product or variation.
		 */
		return apply_filters( 'blazeaid_feed_entry', $entry, $product );
	}

	/**
	 * A product can be surfaced in ChatGPT search when it is published, can
	 * be bought, is in stock and is not hidden from the catalogue.
	 *
	 * @param \WC_Product $product The product or variation.
	 * @param \WC_Product $source  The product whose catalogue visibility applies (the parent for variations).
	 */
	public static function is_eligible_search( \WC_Product $product, \WC_Product $source ): bool {
		return 'publish' === $product->get_status()
			&& $product->is_purchasable()
			&& $product->is_in_stock()
			&& 'hidden' !== $source->get_catalog_visibility();
	}

	/**
	 * Determine the OpenAI availability value for a product.
	 *
	 * @param \WC_Product $product The product or variation.
	 */
	private static function availability( \WC_Product $product ): string {
		// Backorder-enabled products are purchasable; the spec requires an
		// availability_date for 'backorder', which arrives with 1.2.
		return $product->is_in_stock() ? 'in_stock' : 'out_of_stock';
	}

	/**
	 * Generate the feed, streaming CSV and JSON to the uploads directory.
	 *
	 * @return string|\WP_Error JSON file path on success.
	 */
	public static function generate_file() {
		$dir = FeedStorage::dir();
		if ( is_wp_error( $dir ) ) {
			self::set_progress( 'error', 0, self::count_products(), $dir->get_error_message() );
			return $dir;
		}

		if ( ! self::lock() ) {
			return new \WP_Error( 'blazeaid_feed_running', __( 'A feed generation is already running.', 'blaze-ai-discovery-for-woocommerce' ) );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( self::TIME_LIMIT );
		}

		$total = self::count_products();
		self::set_progress( 'running', 0, $total );

		$csv = FeedWriter::open( $dir . '/' . FeedStorage::CSV_FILE );
		if ( is_wp_error( $csv ) ) {
			return self::fail( $csv, $total );
		}
		$json = FeedWriter::open( $dir . '/' . FeedStorage::JSON_FILE );
		if ( is_wp_error( $json ) ) {
			$csv->abort();
			return self::fail( $json, $total );
		}

		$csv->write( FeedFormatter::csv_header() );
		$json->write( "[\n" );

		$count = 0;
		$sink  = static function ( array $entry ) use ( $csv, $json, &$count ): void {
			$csv->write( FeedFormatter::csv_row( $entry ) );
			$json->write( ( $count ? ",\n" : '' ) . wp_json_encode( $entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			$count++;
		};
		$on_page = static function ( int $done, int $total ): void {
			self::set_progress( 'running', $done, $total );
			set_transient( self::LOCK_TRANSIENT, time(), self::LOCK_TTL );
		};

		try {
			self::each_entry( $sink, $on_page );
		} catch ( \Throwable $e ) {
			$csv->abort();
			$json->abort();
			return self::fail( new \WP_Error( 'blazeaid_feed_exception', $e->getMessage() ), $total );
		}

		$json->write( "\n]\n" );

		$committed = $csv->commit();
		if ( is_wp_error( $committed ) ) {
			$json->abort();
			return self::fail( $committed, $total );
		}
		$committed = $json->commit();
		if ( is_wp_error( $committed ) ) {
			return self::fail( $committed, $total );
		}

		FeedStorage::protect_dir( $dir );

		// Store metadata.
		update_option( 'blazeaid_feed_generated_at', current_time( 'mysql', true ) );
		update_option( 'blazeaid_feed_product_count', $count );
		self::set_progress( 'done', $total, $total );
		self::unlock();

		return $json->path();
	}

	/**
	 * Record a queued run so the admin UI shows it before the worker starts.
	 */
	public static function mark_queued(): void {
		$progress = self::progress();
		if ( 'running' === $progress['state'] ) {
			return;
		}
		self::set_progress( 'queued', 0, self::count_products() );
	}

	/**
	 * Progress of the current or last run. A run that stopped reporting
	 * for longer than the lock TTL (killed by memory or time) is reported
	 * as an error rather than running forever.
	 *
	 * @return array{state: string, done: int, total: int, updated_at: string, error: string|null}
	 */
	public static function progress(): array {
		$defaults = [
			'state'      => 'idle',
			'done'       => 0,
			'total'      => 0,
			'updated_at' => '',
			'error'      => null,
		];
		$stored   = get_option( self::PROGRESS_OPTION, [] );
		$progress = is_array( $stored ) ? array_merge( $defaults, array_intersect_key( $stored, $defaults ) ) : $defaults;

		if ( in_array( $progress['state'], [ 'running', 'queued' ], true ) && '' !== $progress['updated_at'] ) {
			$age = time() - (int) strtotime( $progress['updated_at'] . ' UTC' );
			if ( 'running' === $progress['state'] && $age > self::LOCK_TTL ) {
				$progress['state'] = 'error';
				$progress['error'] = __( 'The last feed run stopped without finishing (out of memory or time?). Try again.', 'blaze-ai-discovery-for-woocommerce' );
			}
		}

		return $progress;
	}

	/**
	 * @return \WP_Error The error, after recording it.
	 */
	private static function fail( \WP_Error $error, int $total ): \WP_Error {
		self::set_progress( 'error', 0, $total, $error->get_error_message() );
		self::unlock();
		return $error;
	}

	private static function set_progress( string $state, int $done, int $total, ?string $error = null ): void {
		update_option(
			self::PROGRESS_OPTION,
			[
				'state'      => $state,
				'done'       => $done,
				'total'      => $total,
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
				'error'      => $error,
			],
			false
		);
	}

	private static function lock(): bool {
		if ( false !== get_transient( self::LOCK_TRANSIENT ) ) {
			return false;
		}
		set_transient( self::LOCK_TRANSIENT, time(), self::LOCK_TTL );
		return true;
	}

	private static function unlock(): void {
		delete_transient( self::LOCK_TRANSIENT );
	}

	/**
	 * Public URL of the CSV feed (the format OpenAI ingests).
	 */
	public static function get_feed_url(): string {
		return FeedStorage::csv_url();
	}

	/**
	 * Public URL of the JSON feed (human-readable mirror of the CSV).
	 */
	public static function get_json_url(): string {
		return FeedStorage::json_url();
	}
}
