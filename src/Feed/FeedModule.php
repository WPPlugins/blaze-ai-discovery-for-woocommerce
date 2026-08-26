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

		$controller = new \BlazeAiDiscovery\Rest\FeedController();
		$controller->register();
	}

	public function boot(): void {}
}
