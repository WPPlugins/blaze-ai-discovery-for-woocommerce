<?php
/**
 * Batch product scoring via Action Scheduler (chained chunk pattern).
 *
 * Processes up to 50 products per chunk, checks memory/time between each,
 * schedules the next chunk with a 5 s delay. Progress lives in a transient;
 * a lock option keeps a second chain from starting while one runs.
 *
 * Every chunk resumes from the last product id actually scored (an SQL
 * `ID > last LIMIT 50` cursor), so a chunk cut short by the time or memory
 * limit continues where it stopped instead of being counted complete. A
 * chunk that makes no progress at all is retried at most three times, and a
 * chunk that dies without reporting back is restarted by the healthcheck at
 * most three times; after that the run is marked `failed` with a reason.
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
	public const LOCK_OPTION      = 'blazeaid_scoring_lock';
	private const CHUNK_SIZE      = 50;
	private const DELAY_SECONDS   = 5;
	private const TIME_LIMIT      = 20; // seconds.
	private const MEMORY_PERCENT  = 90;

	/** Progress transient lifetime: a large catalogue on a WP-Cron-paced queue takes hours, not one. */
	private const PROGRESS_TTL = DAY_IN_SECONDS;

	/** A lock older than this (no chunk has reported back) belongs to a dead chain. */
	public const LOCK_TTL = 15 * MINUTE_IN_SECONDS;

	/** Attempts a chunk gets before the run is marked failed (both no-progress retries and healthcheck restarts). */
	public const MAX_CHUNK_ATTEMPTS = 3;

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( self::HOOK, [ $this, 'process_chunk' ], 10, 1 );
		add_action( self::HEALTHCHECK, [ $this, 'check_health' ] );
	}

	/**
	 * Start a full catalog scoring run.
	 *
	 * @return bool False when a chain is already running (fresh lock): nothing was started.
	 */
	public function start(): bool {
		if ( self::locked() ) {
			return false;
		}

		// A stale chain (lock expired) may still have chunk actions queued;
		// they would score the same ids twice under the new run.
		as_unschedule_all_actions( self::HOOK );

		$total = (int) wp_count_posts( 'product' )->publish;

		set_transient( self::PROGRESS_KEY, [
			'status'          => 'running',
			'scored'          => 0,
			'total'           => $total,
			'started_at'      => time(),
			'updated_at'      => time(),
			'last_product_id' => 0,
			'chunk_after_id'  => 0,
			'chunk_attempts'  => 0,
			'restart_from'    => null,
			'restarts'        => 0,
		], self::PROGRESS_TTL );

		update_option( self::LOCK_OPTION, time(), false );

		// Schedule first chunk immediately.
		as_enqueue_async_action( self::HOOK, [ 0 ], self::GROUP );

		// Schedule healthcheck.
		if ( false === as_has_scheduled_action( self::HEALTHCHECK ) ) {
			as_schedule_recurring_action(
				time() + 600,
				600, // 10 minutes.
				self::HEALTHCHECK,
				[],
				self::GROUP
			);
		}

		return true;
	}

	/**
	 * Whether a chain is running and reported back within LOCK_TTL.
	 */
	public static function locked(): bool {
		$progress = self::get_progress();
		if ( ! is_array( $progress ) || 'running' !== ( $progress['status'] ?? '' ) ) {
			return false;
		}

		$lock = (int) get_option( self::LOCK_OPTION, 0 );

		return $lock > 0 && ( time() - $lock ) < self::LOCK_TTL;
	}

	/**
	 * Process a chunk of products starting after the given ID.
	 *
	 * @param int $after_id Process products with ID > this value.
	 */
	public function process_chunk( int $after_id ): void {
		$progress = self::get_progress();
		if ( ! is_array( $progress ) || 'running' !== ( $progress['status'] ?? '' ) ) {
			return; // Cancelled, failed or finished meanwhile.
		}

		$start   = microtime( true );
		$scored  = 0;
		$last_id = $after_id;
		$cut     = false;
		$ids     = $this->product_ids_after( $after_id, self::CHUNK_SIZE );

		foreach ( $ids as $id ) {
			// Check resource limits before each product.
			if ( $this->time_exceeded( $start ) || $this->memory_exceeded() ) {
				$cut = true;
				break;
			}

			$this->score_one( $id );

			$last_id = $id;
			$scored++;
		}

		// Re-read: cancel() may have run meanwhile.
		$progress = self::get_progress();
		if ( ! is_array( $progress ) || 'running' !== ( $progress['status'] ?? '' ) ) {
			return;
		}

		$progress['scored']          = (int) ( $progress['scored'] ?? 0 ) + $scored;
		$progress['last_product_id'] = $last_id;
		$progress['updated_at']      = time();

		if ( 0 === $scored && ! empty( $ids ) ) {
			// Not one product fit: the host is out of time or memory before
			// the first product. Retry this chunk a bounded number of times.
			$attempts = ( (int) ( $progress['chunk_after_id'] ?? -1 ) === $after_id ) ? (int) ( $progress['chunk_attempts'] ?? 0 ) + 1 : 1;

			$progress['chunk_after_id'] = $after_id;
			$progress['chunk_attempts'] = $attempts;

			if ( $attempts >= self::MAX_CHUNK_ATTEMPTS ) {
				$this->fail( $progress, sprintf(
					/* translators: 1: number of attempts, 2: product ID the chunk starts after */
					__( 'Scoring stopped: the chunk after product ID %2$d could not process a single product within the time or memory limit in %1$d attempts. Raise the PHP memory limit or run WP-Cron from a server cron, then click Recalculate All.', 'blaze-ai-discovery-for-woocommerce' ),
					$attempts,
					$after_id
				) );
				return;
			}

			set_transient( self::PROGRESS_KEY, $progress, self::PROGRESS_TTL );
			update_option( self::LOCK_OPTION, time(), false );
			$this->schedule_chunk( $after_id );
			return;
		}

		$progress['chunk_after_id'] = $last_id;
		$progress['chunk_attempts'] = 0;

		// Complete only when this was the last page and nothing cut it short.
		if ( ! $cut && count( $ids ) < self::CHUNK_SIZE ) {
			$progress['status']       = 'complete';
			$progress['completed_at'] = time();
			set_transient( self::PROGRESS_KEY, $progress, self::PROGRESS_TTL );
			as_unschedule_all_actions( self::HEALTHCHECK );
			delete_option( self::LOCK_OPTION );
			return;
		}

		set_transient( self::PROGRESS_KEY, $progress, self::PROGRESS_TTL );
		update_option( self::LOCK_OPTION, time(), false );
		$this->schedule_chunk( $last_id );
	}

	/**
	 * Healthcheck: restart from the last scored id when no chunk is
	 * pending or in progress (the last one died without reporting back). Three restarts
	 * from the same position mean the chunk cannot run here; mark failed.
	 */
	public function check_health(): void {
		$progress = self::get_progress();

		if ( ! is_array( $progress ) || 'running' !== ( $progress['status'] ?? '' ) ) {
			as_unschedule_all_actions( self::HEALTHCHECK );
			return;
		}

		// A chunk that is pending OR currently executing is alive — a
		// mid-execution chunk is not stalled, and restarting over it
		// would start a duplicate chain (red-team verification finding,
		// 2026-08-31).
		$alive = as_get_scheduled_actions( [
			'hook'   => self::HOOK,
			'status' => [ \ActionScheduler_Store::STATUS_PENDING, \ActionScheduler_Store::STATUS_RUNNING ],
			'group'  => self::GROUP,
		] );

		if ( ! empty( $alive ) ) {
			return;
		}

		$from     = (int) ( $progress['last_product_id'] ?? 0 );
		$restarts = ( isset( $progress['restart_from'] ) && (int) $progress['restart_from'] === $from ) ? (int) ( $progress['restarts'] ?? 0 ) + 1 : 1;

		$progress['restart_from'] = $from;
		$progress['restarts']     = $restarts;

		if ( $restarts > self::MAX_CHUNK_ATTEMPTS ) {
			$this->fail( $progress, sprintf(
				/* translators: 1: number of restarts, 2: product ID scoring stalled after */
				__( 'Scoring stopped: the background job died after product ID %2$d and did not get further in %1$d restarts (a PHP fatal or a killed worker, most likely). Check the site\'s error log, then click Recalculate All.', 'blaze-ai-discovery-for-woocommerce' ),
				self::MAX_CHUNK_ATTEMPTS,
				$from
			) );
			return;
		}

		$progress['updated_at'] = time();
		set_transient( self::PROGRESS_KEY, $progress, self::PROGRESS_TTL );
		update_option( self::LOCK_OPTION, time(), false );

		// Stalled — re-enqueue from last position.
		as_enqueue_async_action( self::HOOK, [ $from ], self::GROUP );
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
		as_unschedule_all_actions( self::HOOK );
		as_unschedule_all_actions( self::HEALTHCHECK );
		delete_transient( self::PROGRESS_KEY );
		delete_option( self::LOCK_OPTION );
	}

	/**
	 * Mark the run failed with a reason the Products page can show, and
	 * tear the chain down.
	 */
	private function fail( array $progress, string $reason ): void {
		$progress['status']    = 'failed';
		$progress['reason']    = $reason;
		$progress['failed_at'] = time();
		set_transient( self::PROGRESS_KEY, $progress, self::PROGRESS_TTL );

		as_unschedule_all_actions( self::HOOK );
		as_unschedule_all_actions( self::HEALTHCHECK );
		delete_option( self::LOCK_OPTION );
	}

	private function schedule_chunk( int $after_id ): void {
		as_schedule_single_action(
			time() + self::DELAY_SECONDS,
			self::HOOK,
			[ $after_id ],
			self::GROUP
		);
	}

	/**
	 * Published product ids after $after_id, ascending, at most $limit.
	 *
	 * @return int[]
	 */
	protected function product_ids_after( int $after_id, int $limit ): array {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT %d",
				$after_id,
				$limit
			)
		);

		return array_map( 'intval', is_array( $ids ) ? $ids : [] );
	}

	/**
	 * Score and store one product. Products of a type the scorer does not
	 * handle (subscriptions, bundles) are skipped but still advance the
	 * cursor. Seam for tests.
	 */
	protected function score_one( int $product_id ): void {
		$product = wc_get_product( $product_id );
		if ( ! $product || ! in_array( $product->get_type(), [ 'simple', 'variable', 'grouped', 'external' ], true ) ) {
			return;
		}

		$result = ( new ProductScorer() )->score( $product );
		ScoreStore::save( $product_id, $result );
	}

	protected function time_exceeded( float $start ): bool {
		return ( microtime( true ) - $start ) > self::TIME_LIMIT;
	}

	protected function memory_exceeded(): bool {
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
