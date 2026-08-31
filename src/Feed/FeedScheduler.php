<?php
/**
 * Schedules feed regeneration via Action Scheduler: a daily recurring
 * refresh plus on-demand runs queued by POST /feed/generate.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Feed;

defined( 'ABSPATH' ) || exit;

class FeedScheduler {

	public const HOOK  = 'blazeaid_feed_refresh';
	public const GROUP = 'blazeaid';

	/** Args of an on-demand run; distinguishes it from the daily recurring action (no args). */
	public const MANUAL_ARGS = [ 'trigger' => 'manual' ];

	public function register(): void {
		add_action( self::HOOK, [ $this, 'refresh' ] );
	}

	/**
	 * Schedule daily regeneration.
	 */
	public function schedule(): void {
		if ( false === as_has_scheduled_action( self::HOOK, [], self::GROUP ) ) {
			as_schedule_recurring_action(
				strtotime( 'tomorrow 4:00am' ),
				DAY_IN_SECONDS,
				self::HOOK,
				[],
				self::GROUP
			);
		}
	}

	/**
	 * Queue an on-demand run (no duplicate while one is pending).
	 *
	 * @return bool False when Action Scheduler is unavailable.
	 */
	public static function enqueue(): bool {
		if ( ! function_exists( 'as_enqueue_async_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return false;
		}
		if ( ! as_has_scheduled_action( self::HOOK, self::MANUAL_ARGS, self::GROUP ) ) {
			as_enqueue_async_action( self::HOOK, self::MANUAL_ARGS, self::GROUP );
		}
		return true;
	}

	/**
	 * Refresh the feed file (daily and on-demand runs alike). Errors are
	 * recorded in the feed progress option, where the admin page reads them.
	 */
	public function refresh(): void {
		ChatGptFeedGenerator::generate_file();
	}
}
