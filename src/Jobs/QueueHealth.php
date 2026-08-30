<?php
/**
 * Background-queue health: are our Action Scheduler actions actually running?
 *
 * On hosts where wp-cron.php is page-cached or WP-Cron only fires on visits,
 * the audit, product scoring and visibility fetch sit in the queue and the
 * dashboard waits forever. These helpers tell the admin pages how old the
 * oldest pending blazeaid_* action is, whether a recent one failed, and run
 * the due ones on the current request when the owner asks.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Jobs;

defined( 'ABSPATH' ) || exit;

final class QueueHealth {

	/** Action Scheduler group every blazeaid_* action is queued in. */
	public const GROUP = 'blazeaid';

	/** Hook prefix shared by every action the plugin schedules. */
	public const HOOK_PREFIX = 'blazeaid_';

	/** A pending action older than this is "stuck": WP-Cron has not picked it up. */
	public const STUCK_AFTER_SECONDS = 5 * MINUTE_IN_SECONDS;

	/** Action Scheduler context string for actions processed on demand. */
	public const RUN_CONTEXT = 'blazeaid-manual';

	/** Help page linked from the "background jobs" notice. Filter: blazeaid_wp_cron_faq_url. */
	public const FAQ_URL = 'https://blazecommerce.io/faq/wp-cron-not-running/';

	/** Most pending actions read per query. */
	private const PENDING_LIMIT = 100;

	/** Most recent failed actions reported. */
	private const FAILED_LIMIT = 5;

	/** Past-due actions (all groups) are counted up to this many, then reported as "N+". */
	public const PAST_DUE_CAP = 200;

	/** Most actions processed per run_due_now() call. */
	private const RUN_BATCH = 25;

	/**
	 * Seam for tests: processes the due actions. Signature
	 * fn( array $due_rows, float $deadline ): int processed.
	 *
	 * @var callable|null
	 */
	private static $runner = null;

	/**
	 * Seam for tests: reads the last Action Scheduler log line of an action.
	 * Signature fn( int $action_id ): array{message: string, at: int|null}.
	 *
	 * @var callable|null
	 */
	private static $log_reader = null;

	/**
	 * @param callable|null $runner Null restores the default (Action Scheduler) runner.
	 */
	public static function set_runner( ?callable $runner ): void {
		self::$runner = $runner;
	}

	/**
	 * @param callable|null $reader Null restores the default (ActionScheduler::logger()) reader.
	 */
	public static function set_log_reader( ?callable $reader ): void {
		self::$log_reader = $reader;
	}

	/**
	 * Whether Action Scheduler's query function is loaded.
	 */
	public static function scheduler_available(): bool {
		return function_exists( 'as_get_scheduled_actions' );
	}

	/**
	 * The plugin's pending actions, oldest scheduled first.
	 *
	 * @return array<int, array{id: int, hook: string, args: array, scheduled_at: int}>
	 */
	public static function pending_blazeaid_actions(): array {
		return self::query_ours(
			[
				'status'   => 'pending',
				'group'    => self::GROUP,
				'per_page' => self::PENDING_LIMIT,
				'orderby'  => 'date',
				'order'    => 'ASC',
			]
		);
	}

	/**
	 * Scheduled time of the oldest pending blazeaid_* action, or null when
	 * nothing is pending (or Action Scheduler is unavailable).
	 */
	public static function oldest_pending_at(): ?int {
		$pending = self::pending_blazeaid_actions();
		return $pending ? $pending[0]['scheduled_at'] : null;
	}

	/**
	 * True when the oldest pending action has waited longer than
	 * STUCK_AFTER_SECONDS: the queue is not being processed (or is so far
	 * behind that the owner should be told).
	 *
	 * @param int|null $now Seam for tests; null = time().
	 */
	public static function is_stuck( ?int $now = null ): bool {
		$oldest = self::oldest_pending_at();
		if ( null === $oldest ) {
			return false;
		}
		return ( ( $now ?? time() ) - $oldest ) > self::STUCK_AFTER_SECONDS;
	}

	/**
	 * Most recent failed blazeaid_* actions (newest first) with the last
	 * Action Scheduler log line, so the dashboard can show why an audit
	 * that did run never produced a result.
	 *
	 * @return array<int, array{hook: string, message: string, at: int|null}>
	 */
	public static function recent_failures(): array {
		$rows = self::query_ours(
			[
				'status'   => 'failed',
				'group'    => self::GROUP,
				'per_page' => self::FAILED_LIMIT,
				'orderby'  => 'date',
				'order'    => 'DESC',
			]
		);
		// query_ours() sorts oldest first; failures read newest first.
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return $b['scheduled_at'] <=> $a['scheduled_at'];
			}
		);

		$failed = [];
		foreach ( $rows as $row ) {
			$log      = self::read_log( $row['id'] );
			$failed[] = [
				'hook'    => $row['hook'],
				'message' => $log['message'],
				'at'      => $log['at'] ?? $row['scheduled_at'],
			];
		}
		return $failed;
	}

	/**
	 * Past-due actions across every group (the whole site's backlog), capped
	 * at PAST_DUE_CAP. Returns the count, or "200+" when capped.
	 *
	 * @return int|string
	 */
	public static function past_due_count() {
		if ( ! self::scheduler_available() ) {
			return 0;
		}

		$ids = as_get_scheduled_actions(
			[
				'status'       => 'pending',
				'date'         => self::now_object(),
				'date_compare' => '<=',
				'per_page'     => self::PAST_DUE_CAP,
			],
			'ids'
		);
		$count = is_array( $ids ) ? count( $ids ) : 0;

		return $count >= self::PAST_DUE_CAP ? self::PAST_DUE_CAP . '+' : $count;
	}

	/**
	 * Everything the admin pages need to decide whether to show the
	 * background-jobs notice and which branch of it.
	 *
	 * @param int|null $now Seam for tests; null = time().
	 * @return array{stuck: bool, pending: int, pending_due: int, oldest_pending_age_s: int|null, past_due: int|string, failed: array, wp_cron_disabled: bool, alternate_cron: bool, faq_url: string}
	 */
	public static function health( ?int $now = null ): array {
		$now     = $now ?? time();
		$pending = self::pending_blazeaid_actions();
		$oldest  = $pending ? $pending[0]['scheduled_at'] : null;
		$due     = array_filter(
			$pending,
			static function ( array $row ) use ( $now ): bool {
				return $row['scheduled_at'] <= $now;
			}
		);

		return [
			'stuck'                => null !== $oldest && ( $now - $oldest ) > self::STUCK_AFTER_SECONDS,
			'pending'              => count( $pending ),
			'pending_due'          => count( $due ),
			'oldest_pending_age_s' => null === $oldest ? null : max( 0, $now - $oldest ),
			'past_due'             => self::past_due_count(),
			'failed'               => self::recent_failures(),
			'wp_cron_disabled'     => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'alternate_cron'       => defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON,
			'faq_url'              => self::faq_url(),
		];
	}

	/**
	 * Process the plugin's due actions on this request, within a time budget.
	 *
	 * With Action Scheduler loaded the due blazeaid actions are claimed by
	 * group and handed one at a time to ActionScheduler_QueueRunner::process_action()
	 * (same logging, failure handling and recurrence as a cron run). Without
	 * the runner class nothing is processed: firing the hooks by hand would
	 * complete or cancel actions without rescheduling the recurring ones.
	 *
	 * @param int $budget_seconds Stop claiming new actions once this much time has passed.
	 * @return array{processed: int, remaining_due: int, remaining_pending: int}
	 */
	public static function run_due_now( int $budget_seconds = 20 ): array {
		$budget_seconds = max( 0, $budget_seconds );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( $budget_seconds + 60 );
		}

		$deadline = microtime( true ) + $budget_seconds;
		$now      = time();
		$due      = array_values(
			array_filter(
				self::pending_blazeaid_actions(),
				static function ( array $row ) use ( $now ): bool {
					return $row['scheduled_at'] <= $now;
				}
			)
		);

		$processed = 0;
		if ( $due ) {
			$runner    = self::$runner ?? [ self::class, 'default_runner' ];
			$processed = (int) $runner( $due, $deadline );
		}

		$after = self::pending_blazeaid_actions();
		$now   = time();

		return [
			'processed'         => $processed,
			// Still due: what the notice reports. Recurring actions scheduled
			// for later (feed refresh, retention, monthly visibility) are not.
			'remaining_due'     => count(
				array_filter(
					$after,
					static function ( array $row ) use ( $now ): bool {
						return $row['scheduled_at'] <= $now;
					}
				)
			),
			'remaining_pending' => count( $after ),
		];
	}

	/**
	 * The help URL for the background-jobs notice.
	 */
	public static function faq_url(): string {
		/**
		 * Filters the "How to fix" link shown when background jobs are not running.
		 *
		 * @param string $url Defaults to the Blaze Commerce FAQ page.
		 */
		$url = apply_filters( 'blazeaid_wp_cron_faq_url', self::FAQ_URL );
		$url = is_string( $url ) ? esc_url_raw( $url ) : '';
		return '' !== $url ? $url : self::FAQ_URL;
	}

	/**
	 * Default runner: claim our due actions and process them through Action
	 * Scheduler's own runner. Without the runner class (never the case when
	 * as_get_scheduled_actions() exists) nothing is processed.
	 *
	 * @param array<int, array{id: int, hook: string, args: array, scheduled_at: int}> $due      Due rows, oldest first (unused by the AS path, which claims its own).
	 * @param float                                                                $deadline microtime() after which no new action starts.
	 */
	private static function default_runner( array $due, float $deadline ): int { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- runner seam signature.
		if ( class_exists( 'ActionScheduler' ) && class_exists( 'ActionScheduler_QueueRunner' ) ) {
			return self::run_through_action_scheduler( $deadline );
		}

		return 0;
	}

	/**
	 * Claim due actions in our group and process each through the queue
	 * runner, releasing whatever the budget did not reach.
	 */
	private static function run_through_action_scheduler( float $deadline ): int {
		$processed = 0;
		$store     = null;
		$claim     = null;
		try {
			$store  = \ActionScheduler::store();
			$claim  = $store->stake_claim( self::RUN_BATCH, null, [], self::GROUP );
			$runner = \ActionScheduler_QueueRunner::instance();
			foreach ( $claim->get_actions() as $action_id ) {
				if ( microtime( true ) >= $deadline ) {
					break;
				}
				$runner->process_action( (int) $action_id, self::RUN_CONTEXT );
				$processed++;
			}
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- a claim that cannot be staked, or a runner error, leaves the rest of the queue as it was.
			// Reported through remaining_due.
		} finally {
			// Never leave claimed rows behind: a stale claim hides them from
			// every runner until Action Scheduler expires it (5 min).
			if ( null !== $claim && null !== $store ) {
				try {
					$store->release_claim( $claim );
				} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- nothing more to do.
					// Nothing more to do.
				}
			}
		}
		return $processed;
	}

	/**
	 * Query Action Scheduler and keep only blazeaid_* hooks, normalised to
	 * plain rows sorted oldest first.
	 *
	 * @param array $args as_get_scheduled_actions() query.
	 * @return array<int, array{id: int, hook: string, args: array, scheduled_at: int}>
	 */
	private static function query_ours( array $args ): array {
		if ( ! self::scheduler_available() ) {
			return [];
		}

		$actions = as_get_scheduled_actions( $args );
		if ( ! is_array( $actions ) ) {
			return [];
		}

		$rows = [];
		foreach ( $actions as $id => $action ) {
			if ( ! is_object( $action ) || ! method_exists( $action, 'get_hook' ) ) {
				continue;
			}
			$hook = (string) $action->get_hook();
			if ( 0 !== strpos( $hook, self::HOOK_PREFIX ) ) {
				continue;
			}
			$rows[] = [
				'id'           => (int) $id,
				'hook'         => $hook,
				'args'         => method_exists( $action, 'get_args' ) ? (array) $action->get_args() : [],
				'scheduled_at' => self::scheduled_at( (int) $id, $action ),
			];
		}

		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return $a['scheduled_at'] <=> $b['scheduled_at'];
			}
		);

		return $rows;
	}

	/**
	 * When the action is (or was) due: the schedule's own date (already on
	 * the loaded action, no query). Async actions carry a null schedule, so
	 * for those the store's date column (creation time) is read instead.
	 *
	 * @param object $action ActionScheduler_Action (or a stand-in).
	 */
	private static function scheduled_at( int $id, object $action ): int {
		if ( method_exists( $action, 'get_schedule' ) ) {
			$schedule = $action->get_schedule();
			if ( is_object( $schedule ) && method_exists( $schedule, 'get_date' ) ) {
				$date = $schedule->get_date();
				if ( $date instanceof \DateTimeInterface ) {
					return $date->getTimestamp();
				}
			}
		}

		if ( class_exists( 'ActionScheduler' ) ) {
			try {
				$date = \ActionScheduler::store()->get_date( $id );
				if ( $date instanceof \DateTimeInterface ) {
					return $date->getTimestamp();
				}
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- fall through to now.
				// Fall through.
			}
		}

		return time();
	}

	/**
	 * Multibyte-safe truncation (mbstring is optional on PHP).
	 */
	private static function truncate( string $text, int $length ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
	}

	/**
	 * Last log line of an action (Action Scheduler records "action failed:
	 * <error>" there).
	 *
	 * @return array{message: string, at: int|null}
	 */
	private static function read_log( int $action_id ): array {
		if ( null !== self::$log_reader ) {
			$log = ( self::$log_reader )( $action_id );
			return [
				'message' => (string) ( $log['message'] ?? '' ),
				'at'      => isset( $log['at'] ) ? (int) $log['at'] : null,
			];
		}

		if ( ! class_exists( 'ActionScheduler' ) ) {
			return [ 'message' => '', 'at' => null ];
		}

		try {
			$entries = \ActionScheduler::logger()->get_logs( $action_id );
		} catch ( \Throwable $e ) {
			return [ 'message' => '', 'at' => null ];
		}

		$last = is_array( $entries ) && $entries ? end( $entries ) : null;
		if ( ! is_object( $last ) || ! method_exists( $last, 'get_message' ) ) {
			return [ 'message' => '', 'at' => null ];
		}

		$at = method_exists( $last, 'get_date' ) ? $last->get_date() : null;

		return [
			'message' => self::truncate( trim( (string) $last->get_message() ), 300 ),
			'at'      => $at instanceof \DateTimeInterface ? $at->getTimestamp() : null,
		];
	}

	/**
	 * "Now" as the object Action Scheduler's date filters expect.
	 */
	private static function now_object(): \DateTime {
		if ( function_exists( 'as_get_datetime_object' ) ) {
			return as_get_datetime_object();
		}
		return new \DateTime( 'now', new \DateTimeZone( 'UTC' ) );
	}
}
