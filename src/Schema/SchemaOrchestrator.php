<?php
/**
 * Selects and activates the appropriate schema strategy.
 *
 * Detection runs on init. Only one strategy is active at a time.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Schema;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Schema\Strategies\StrategyInterface;
use BlazeAiDiscovery\Schema\Strategies\YoastStrategy;
use BlazeAiDiscovery\Schema\Strategies\RankMathStrategy;
use BlazeAiDiscovery\Schema\Strategies\WooCommerceNativeStrategy;
use BlazeAiDiscovery\Schema\Strategies\StandaloneStrategy;

class SchemaOrchestrator {

	private ?StrategyInterface $strategy = null;

	/**
	 * Detect the active schema system and register the appropriate strategy.
	 */
	public function init(): void {
		$detected = CompatibilityDetector::detect();

		switch ( $detected ) {
			case CompatibilityDetector::YOAST:
				$this->strategy = new YoastStrategy();
				break;

			case CompatibilityDetector::RANK_MATH:
				$this->strategy = new RankMathStrategy();
				break;

			case CompatibilityDetector::WOOCOMMERCE_NATIVE:
				$this->strategy = new WooCommerceNativeStrategy();
				break;

			case CompatibilityDetector::SCHEMA_PRO:
				// Schema Pro does not replace WC_Structured_Data — augment
				// WooCommerce's block; a second standalone block would
				// duplicate Product with conflicting prices (adm-F8).
				$this->strategy = new WooCommerceNativeStrategy();
				break;

			case CompatibilityDetector::STANDALONE:
			default:
				$this->strategy = new StandaloneStrategy();
				break;
		}

		$this->strategy->register();
	}

	/**
	 * Get the active strategy (for debugging/admin display).
	 */
	public function get_strategy(): ?StrategyInterface {
		return $this->strategy;
	}
}
