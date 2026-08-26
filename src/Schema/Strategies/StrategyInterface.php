<?php
/**
 * Interface for schema augmentation strategies.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Schema\Strategies;

defined( 'ABSPATH' ) || exit;

interface StrategyInterface {

	/**
	 * Register hooks to augment schema output.
	 */
	public function register(): void;
}
