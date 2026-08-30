<?php
/**
 * Batch product scoring via Action Scheduler (chained chunk pattern).
 *
 * Processes up to 50 products per chunk, checks memory/time between each,
 * schedules next chunk with 5s delay. Progress stored in transient.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Scoring;

defined( 'ABSPATH' ) || exit;

class BatchScorer {

	public const HOOK             = 'blazeaid_batch_score';
	public const GROUP            = 'blazeaid';
	private const HEALTHCHECK     = 'blazeaid_batch_score_healthcheck';
	public const PROGRESS_KEY     = 'blazeaid_scoring_progress';
	private const CHUNK_SIZE      = 50;
	private const DELAY_SECONDS   = 5;
	private const TIME_LIMIT      = 20; // seconds.
	private const MEMORY_PERCENT  = 90;

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( self::HOOK, [ $this, 'process_chunk' ], 10, 1 );
		add_action( self::HEALTHCHECK, [ $this, 'check_health' ] );
	}

	/**
	 * Start a full catalog scoring run.
	 */
	public function start(): void {
		$total = (int) wp_count_posts( 'product' )->publish;

		set_transient( self::PROGRESS_KEY, [
			'status'          => 'running',
			'scored'          => 0,
			'total'           => $total,
			'started_at'      => time(),
			'last_product_id' => 0,
		], HOUR_IN_SECONDS );

		// Schedule first chunk immediately.
		as_enqueue_async_action( self::HOOK, [ 0 ], 'blazeaid' );

		// Schedule healthcheck.
		if ( false === as_has_scheduled_action( self::HEALTHCHECK ) ) {
			as_schedule_recurring_action(
				time() + 600,
				600, // 10 minutes.
				self::HEALTHCHECK,
				[],
				'blazeaid'
			);
		}
	}

	/**
	 * Process a chunk of products starting after the given ID.
	 *
	 * @param int $after_id Process products with ID > this value.
	 */
	public function process_chunk( int $after_id ): void {
		$scorer   = new ProductScorer();
		$start    = microtime( true );
		$scored   = 0;
		$last_id  = $after_id;

		$products = wc_get_products( [
			'status'  => 'publish',
			'limit'   => self::CHUNK_SIZE,
			'orderby' => 'ID',
			'order'   => 'ASC',
			'return'  => 'objects',
			'type'    => [ 'simple', 'variable', 'grouped', 'external' ],
			'include' => [],
			'exclude' => [],
			// Get products with ID > $after_id.
		] );

		// Manual filter for ID > after_id since wc_get_products doesn't support it directly.
		$filtered = [];
		foreach ( $products as $product ) {
			if ( $product->get_id() > $after_id ) {
				$filtered[] = $product;
			}
		}

		// If manual filter returned nothing, use a direct query.
		if ( empty( $filtered ) ) {
			global $wpdb;
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT %d",
					$after_id,
					self::CHUNK_SIZE
				)
			);
			foreach ( $ids as $id ) {
				$product = wc_get_product( (int) $id );
				if ( $product ) {
					$filtered[] = $product;
				}
			}
		}

		foreach ( $filtered as $product ) {
			// Check resource limits before each product.
			if ( $this->time_exceeded( $start ) || $this->memory_exceeded() ) {
				break;
			}

			$result = $scorer->score( $product );
			ScoreStore::save( $product->get_id(), $result );

			$last_id = $product->get_id();
			$scored++;
		}

		// Update progress.
		$progress = get_transient( self::PROGRESS_KEY );
		if ( is_array( $progress ) ) {
			$progress['scored']          += $scored;
			$progress['last_product_id']  = $last_id;

			if ( empty( $filtered ) || count( $filtered ) < self::CHUNK_SIZE ) {
				// All done.
				$progress['status'] = 'complete';
				as_unschedule_all_actions( self::HEALTHCHECK, [], 'blazeaid' );
			}

			set_transient( self::PROGRESS_KEY, $progress, HOUR_IN_SECONDS );
		}

		// Schedule next chunk if there's more.
		if ( ! empty( $filtered ) && count( $filtered ) >= self::CHUNK_SIZE ) {
			as_schedule_single_action(
				time() + self::DELAY_SECONDS,
				self::HOOK,
				[ $last_id ],
				'blazeaid'
			);
		}
	}

	/**
	 * Healthcheck: restart if progress stalled.
	 */
	public function check_health(): void {
		$progress = get_transient( self::PROGRESS_KEY );

		if ( ! is_array( $progress ) || 'running' !== $progress['status'] ) {
			as_unschedule_all_actions( self::HEALTHCHECK, [], 'blazeaid' );
			return;
		}

		// Check if there's already a pending chunk action.
		$pending = as_get_scheduled_actions( [
			'hook'   => self::HOOK,
			'status' => \ActionScheduler_Store::STATUS_PENDING,
			'group'  => 'blazeaid',
		] );

		if ( empty( $pending ) ) {
			// Stalled — re-enqueue from last position.
			as_enqueue_async_action(
				self::HOOK,
				[ $progress['last_product_id'] ],
				'blazeaid'
			);
		}
	}

	/**
	 * Get current progress.
	 *
	 * @return array|null Progress data or null if not running.
	 */
	public static function get_progress(): ?array {
		$progress = get_transient( self::PROGRESS_KEY );
		return is_array( $progress ) ? $progress : null;
	}

	/**
	 * Cancel a running batch.
	 */
	public function cancel(): void {
		as_unschedule_all_actions( self::HOOK, [], 'blazeaid' );
		as_unschedule_all_actions( self::HEALTHCHECK, [], 'blazeaid' );
		delete_transient( self::PROGRESS_KEY );
	}

	private function time_exceeded( float $start ): bool {
		return ( microtime( true ) - $start ) > self::TIME_LIMIT;
	}

	private function memory_exceeded(): bool {
		$limit = $this->get_memory_limit();
		return ( memory_get_usage( true ) / $limit ) * 100 > self::MEMORY_PERCENT;
	}

	private function get_memory_limit(): int {
		$limit = ini_get( 'memory_limit' );
		if ( '-1' === $limit ) {
			return PHP_INT_MAX;
		}

		$value = (int) $limit;
		$unit  = strtolower( substr( $limit, -1 ) );

		switch ( $unit ) {
			case 'g':
				$value *= 1024;
				// Fall through.
			case 'm':
				$value *= 1024;
				// Fall through.
			case 'k':
				$value *= 1024;
		}

		return $value;
	}
}
