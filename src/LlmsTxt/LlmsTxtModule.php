<?php

namespace BlazeAiDiscovery\LlmsTxt;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

class LlmsTxtModule implements ModuleInterface {

	private Container $container;

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		$rewriter = new LlmsTxtRewriter();
		$rewriter->register();

		// Invalidate cache on relevant changes.
		add_action( 'update_option_blogname', [ LlmsTxtGenerator::class, 'invalidate' ] );
		add_action( 'update_option_blogdescription', [ LlmsTxtGenerator::class, 'invalidate' ] );
		add_action( 'created_product_cat', [ LlmsTxtGenerator::class, 'invalidate' ] );
		add_action( 'edited_product_cat', [ LlmsTxtGenerator::class, 'invalidate' ] );
		add_action( 'delete_product_cat', [ LlmsTxtGenerator::class, 'invalidate' ] );
	}

	public function boot(): void {}
}
