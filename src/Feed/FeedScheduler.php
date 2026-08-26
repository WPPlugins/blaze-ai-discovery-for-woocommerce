<?php
/**
 * Schedules daily feed regeneration via Action Scheduler.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Feed;

defined( 'ABSPATH' ) || exit;

class FeedScheduler {

	private const HOOK = 'blazeaid_feed_refresh';

	public function register(): void {
		add_action( self::HOOK, [ $this, 'refresh' ] );
	}

	/**
	 * Schedule daily regeneration.
	 */
	public function schedule(): void {
		if ( false === as_has_scheduled_action( self::HOOK ) ) {
			as_schedule_recurring_action(
				strtotime( 'tomorrow 4:00am' ),
				DAY_IN_SECONDS,
				self::HOOK,
				[],
				'blazeaid'
			);
		}
	}

	/**
	 * Refresh the feed file.
	 */
	public function refresh(): void {
		ChatGptFeedGenerator::generate_file();
	}
}
