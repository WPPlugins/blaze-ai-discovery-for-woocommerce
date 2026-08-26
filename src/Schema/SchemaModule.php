<?php
/**
 * Schema enhancement feature module.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Schema;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

class SchemaModule implements ModuleInterface {

	private Container $container;
	private SchemaOrchestrator $orchestrator;

	public function __construct( Container $container ) {
		$this->container    = $container;
		$this->orchestrator = new SchemaOrchestrator();
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		// Schema strategy selection runs immediately (needs to hook early).
		$this->orchestrator->init();
	}

	public function boot(): void {
		// Nothing to boot.
	}
}
