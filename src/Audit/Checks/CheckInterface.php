<?php

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

interface CheckInterface {

	/**
	 * Human-readable check name.
	 */
	public function name(): string;

	/**
	 * Run the check.
	 *
	 * @return array{status: string, message: string} Status is 'pass', 'warning', or 'fail'.
	 */
	public function run(): array;
}
