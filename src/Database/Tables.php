<?php
/**
 * Table name constants and schema definitions.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Database;

defined( 'ABSPATH' ) || exit;

class Tables {

	public static function visits(): string {
		global $wpdb;
		return $wpdb->prefix . 'blazeaid_visits';
	}

	public static function orders(): string {
		global $wpdb;
		return $wpdb->prefix . 'blazeaid_orders';
	}

	public static function scores(): string {
		global $wpdb;
		return $wpdb->prefix . 'blazeaid_scores';
	}

	public static function endpoint_log(): string {
		global $wpdb;
		return $wpdb->prefix . 'blazeaid_endpoint_log';
	}

	public static function audits(): string {
		global $wpdb;
		return $wpdb->prefix . 'blazeaid_audits';
	}

	/**
	 * All table names for cleanup/uninstall.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return [
			self::visits(),
			self::orders(),
			self::scores(),
			self::endpoint_log(),
			self::audits(),
		];
	}
}
