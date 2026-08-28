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

		// Schedule to run in the background, not on this page load.
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::AUDIT_HOOK, [], self::AUDIT_GROUP );
		}
	}

	/**
	 * Run the audit in the background via Action Scheduler.
	 */
	public function run_audit_async(): void {
		$runner = new AuditRunner();
		$runner->run();
	}
}
