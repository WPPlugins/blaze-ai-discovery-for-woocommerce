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
		// Plugin load order is alphabetical, so this module's register() (on
		// plugins_loaded) can run before an SEO plugin has bootstrapped -
		// e.g. Rank Math's \RankMath\Helper::is_module_active() would then
		// report every module off, and RankMathStrategy would wrongly
		// register the native WooCommerce fallback alongside Rank Math's own
		// Product block. Defer to init:0, after every plugin's plugins_loaded
		// callback has run; the augment filters themselves fire far later
		// (wp_footer / structured-data generation), so nothing is lost.
		add_action( 'init', [ $this->orchestrator, 'init' ], 0 );
	}

	public function boot(): void {
		// Nothing to boot.
	}
}
