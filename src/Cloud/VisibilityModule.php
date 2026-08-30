<?php
/**
 * Visibility module — REST registration, monthly refresh scheduling.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Cloud;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

final class VisibilityModule implements ModuleInterface {

	/** Async (one-off) refresh: enqueued by the REST layer or the page. */
	public const HOOK = 'blazeaid_visibility_refresh';

	/**
	 * Recurring monthly refresh. A separate hook so a pending monthly action
	 * never masks the "is an async refresh already queued?" check.
	 */
	public const MONTHLY_HOOK = 'blazeaid_visibility_monthly';

	/** Action Scheduler group shared with the audit. */
	public const GROUP = 'blazeaid';

	/** 03:00 UTC on the 2nd of every month (the service computes a month lazily after the 1st). */
	public const MONTHLY_CRON = '0 3 2 * *';

	/**
	 * Transient remembering that the monthly action is known to be scheduled,
	 * so admin_init does not query the Action Scheduler store on every admin
	 * request. Cleared when consent changes either way.
	 */
	public const SCHED_TRANSIENT = 'blazeaid_visibility_sched';

	/** How long the "already scheduled" answer is trusted. */
	private const SCHED_TTL = 12 * HOUR_IN_SECONDS;

	private Container $container;

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		$controller = new \BlazeAiDiscovery\Rest\VisibilityController();
		$controller->register();

		add_action( self::HOOK, [ VisibilityClient::class, 'refresh' ] );
		add_action( self::MONTHLY_HOOK, [ VisibilityClient::class, 'refresh' ] );

		add_action( 'admin_init', [ $this, 'maybe_schedule' ] );
		add_action( 'blazeaid_consent_granted', [ $this, 'on_consent_granted' ] );
		add_action( 'blazeaid_consent_revoked', [ $this, 'unschedule' ] );
	}

	public function boot(): void {}

	/**
	 * Schedule the recurring monthly refresh once consent is granted. Never
	 * runs a refresh on this request. Skipped on admin-ajax and REST requests
	 * (admin_init fires there too) and short-circuited by a 12 h transient
	 * once the action is known to exist.
	 */
	public function maybe_schedule(): void {
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		if ( ! Consent::granted() || ! self::scheduler_available() || ! function_exists( 'as_schedule_cron_action' ) ) {
			return;
		}

		if ( get_transient( self::SCHED_TRANSIENT ) ) {
			return;
		}

		if ( ! as_has_scheduled_action( self::MONTHLY_HOOK, null, self::GROUP ) ) {
			as_schedule_cron_action( time(), self::MONTHLY_CRON, self::MONTHLY_HOOK, [], self::GROUP );
		}

		set_transient( self::SCHED_TRANSIENT, 1, self::SCHED_TTL );
	}

	/**
	 * Consent (re)granted: the next admin request must look at the scheduler
	 * again rather than trust a cached "scheduled" answer.
	 */
	public function forget_schedule_check(): void {
		delete_transient( self::SCHED_TRANSIENT );
	}

	/**
	 * Consent granted (REST route, admin notice form or the onboarding
	 * modal): forget the cached schedule answer and queue the first
	 * visibility fetch right away, so the report is waiting when the owner
	 * opens the AI Visibility page. enqueue_refresh() never queues twice, so
	 * the page's own GET /visibility landing on the same request is safe.
	 */
	public function on_consent_granted(): void {
		$this->forget_schedule_check();
		self::enqueue_refresh();
	}

	/**
	 * Consent revoked: drop the schedule, any queued refresh and the cached
	 * cloud-derived payload.
	 */
	public function unschedule(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::MONTHLY_HOOK, [], self::GROUP );
			as_unschedule_all_actions( self::HOOK, [], self::GROUP );
		}

		delete_transient( self::SCHED_TRANSIENT );
		PayloadCache::delete( VisibilityClient::CACHE_KEY );
	}

	/**
	 * Queue a one-off background refresh unless one is already pending.
	 *
	 * @return bool False when Action Scheduler is unavailable (nothing queued).
	 */
	public static function enqueue_refresh(): bool {
		if ( ! self::scheduler_available() ) {
			return false;
		}

		if ( ! as_has_scheduled_action( self::HOOK, null, self::GROUP ) ) {
			as_enqueue_async_action( self::HOOK, [], self::GROUP );
		}

		return true;
	}

	private static function scheduler_available(): bool {
		return function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_has_scheduled_action' );
	}
}
