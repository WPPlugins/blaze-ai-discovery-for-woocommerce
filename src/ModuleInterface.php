<?php
/**
 * Interface for feature modules.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery;

defined( 'ABSPATH' ) || exit;

interface ModuleInterface {

	/**
	 * Module tier: 'free' or 'paid'.
	 */
	public function get_tier(): string;

	/**
	 * Register hooks, filters, and services.
	 */
	public function register(): void;

	/**
	 * Boot the module after all modules are registered.
	 */
	public function boot(): void;
}
