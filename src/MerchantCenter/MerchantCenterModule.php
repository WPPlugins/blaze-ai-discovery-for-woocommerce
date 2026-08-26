<?php

namespace BlazeAiDiscovery\MerchantCenter;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

class MerchantCenterModule implements ModuleInterface {

	private Container $container;

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		$controller = new \BlazeAiDiscovery\Rest\MerchantCenterController();
		$controller->register();
	}

	public function boot(): void {}
}
