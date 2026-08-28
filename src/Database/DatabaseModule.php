<?php
/**
 * Database module — owns retention scheduling.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Database;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

class DatabaseModule implements ModuleInterface {

	private Container $container;
	private RetentionCleanup $cleanup;

	public function __construct( Container $container ) {
		$this->container = $container;
		$this->cleanup   = new RetentionCleanup();
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		$this->cleanup->register();
		add_action( 'admin_init', [ $this, 'maybe_schedule' ] );
	}

	public function boot(): void {}

	/**
	 * Schedule the daily retention job once Action Scheduler is available.
	 */
	public function maybe_schedule(): void {
		if ( function_exists( 'as_has_scheduled_action' ) ) {
			$this->cleanup->schedule();
		}
	}
}
