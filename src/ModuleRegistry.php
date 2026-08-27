<?php
/**
 * Registers and boots feature modules based on tier and license.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery;

defined( 'ABSPATH' ) || exit;

class ModuleRegistry {

	private Container $container;

	/** @var ModuleInterface[] */
	private array $modules = [];

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	public function register_modules(): void {
		$module_classes = [
			Attribution\AttributionModule::class,
			Scoring\ScoringModule::class,
			Schema\SchemaModule::class,
			Feed\FeedModule::class,
			MerchantCenter\MerchantCenterModule::class,
			LlmsTxt\LlmsTxtModule::class,
			Cloud\CloudModule::class,
			Audit\AuditModule::class,
			Admin\AdminModule::class,
		];

		$license = $this->container->get( 'license' );

		foreach ( $module_classes as $class ) {
			$module = new $class( $this->container );

			if ( 'paid' === $module->get_tier() && ! $license->is_active() ) {
				continue;
			}

			$this->modules[] = $module;
		}
	}

	public function boot_modules(): void {
		foreach ( $this->modules as $module ) {
			$module->register();
		}

		foreach ( $this->modules as $module ) {
			$module->boot();
		}
	}

	/**
	 * @return ModuleInterface[]
	 */
	public function get_modules(): array {
		return $this->modules;
	}
}
