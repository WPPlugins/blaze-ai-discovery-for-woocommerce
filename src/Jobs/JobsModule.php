<?php
/**
 * Jobs module — background-queue health and on-demand processing routes.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Jobs;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

class JobsModule implements ModuleInterface {

	private Container $container;

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		$controller = new \BlazeAiDiscovery\Rest\JobsController();
		$controller->register();
	}

	public function boot(): void {}
}
