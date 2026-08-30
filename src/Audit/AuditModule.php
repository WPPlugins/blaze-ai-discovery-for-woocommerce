<?php

namespace BlazeAiDiscovery\Audit;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

class AuditModule implements ModuleInterface {

	/** Action Scheduler hook that runs a full audit in the background. */
	public const AUDIT_HOOK = 'blazeaid_run_audit';

	/** Action Scheduler group for every audit action. */
	public const AUDIT_GROUP = 'blazeaid';

	private Container $container;

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		$controller = new \BlazeAiDiscovery\Rest\AuditController();
		$controller->register();

		// Handle async audit via Action Scheduler.
		add_action( self::AUDIT_HOOK, [ $this, 'run_audit_async' ] );

		// Schedule audit on activation (non-blocking).
		add_action( 'admin_init', [ $this, 'maybe_schedule_activation_audit' ] );

		// Cloud checks turned on: re-run the audit so the outside-in probe
		// and Core Web Vitals rows have a result without a manual re-run.
		add_action( 'blazeaid_consent_granted', [ $this, 'enqueue_audit' ] );
	}

	public function boot(): void {}

	/**
	 * Schedule audit asynchronously — never block admin page load.
	 */
	public function maybe_schedule_activation_audit(): void {
		if ( ! get_option( 'blazeaid_needs_activation_audit' ) ) {
			return;
		}

		delete_option( 'blazeaid_needs_activation_audit' );

		// Schedule to run in the background, not on this page load. Activation
		// may already have queued it (Onboarding::schedule_first_audit).
		$this->enqueue_audit();
	}

	/**
	 * Queue a background audit unless one is already pending. Never runs
	 * the audit on this request.
	 *
	 * @return bool False when Action Scheduler is unavailable (nothing queued).
	 */
	public function enqueue_audit(): bool {
		if ( ! function_exists( 'as_enqueue_async_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return false;
		}

		if ( ! as_has_scheduled_action( self::AUDIT_HOOK, null, self::AUDIT_GROUP ) ) {
			as_enqueue_async_action( self::AUDIT_HOOK, [], self::AUDIT_GROUP );
		}

		return true;
	}

	/**
	 * Run the audit in the background via Action Scheduler.
	 */
	public function run_audit_async(): void {
		$runner = new AuditRunner();
		$runner->run();
	}
}
