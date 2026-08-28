<?php

namespace BlazeAiDiscovery\Feed;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

class FeedModule implements ModuleInterface {

	private Container $container;

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	public function get_tier(): string {
		return 'free'; // Free during launch phase (first 60 days all free per requirements).
	}

	public function register(): void {
		$scheduler = new FeedScheduler();
		$scheduler->register();

		add_action( 'admin_init', static function () use ( $scheduler ) {
			if ( function_exists( 'as_has_scheduled_action' ) ) {
				$scheduler->schedule();
			}
		} );

		$controller = new \BlazeAiDiscovery\Rest\FeedController();
		$controller->register();
	}

	public function boot(): void {}
}
