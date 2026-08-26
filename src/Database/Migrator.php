<?php
/**
 * Versioned schema migrations using dbDelta.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Database;

defined( 'ABSPATH' ) || exit;

class Migrator {

	private const VERSION_OPTION = 'blazeaid_db_version';
	private const TARGET_VERSION = 1;

	public function run(): void {
		$current = (int) get_option( self::VERSION_OPTION, 0 );

		if ( $current >= self::TARGET_VERSION ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		if ( $current < 1 ) {
			$this->migrate_v1();
		}

		update_option( self::VERSION_OPTION, self::TARGET_VERSION );
	}

	/**
	 * Check if migrations are needed (for admin notices, etc.).
	 */
	public function needs_migration(): bool {
		return (int) get_option( self::VERSION_OPTION, 0 ) < self::TARGET_VERSION;
	}

	private function migrate_v1(): void {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();

		$visits = Tables::visits();
		$sql[]  = "CREATE TABLE {$visits} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			visited_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			platform varchar(50) NOT NULL,
			detection_method varchar(20) NOT NULL,
			referrer_url varchar(2048) DEFAULT NULL,
			landing_url varchar(2048) NOT NULL,
			product_id bigint(20) unsigned DEFAULT NULL,
			visitor_hash varchar(32) NOT NULL,
			utm_source varchar(255) DEFAULT NULL,
			utm_medium varchar(255) DEFAULT NULL,
			utm_campaign varchar(255) DEFAULT NULL,
			search_query varchar(512) DEFAULT NULL,
			PRIMARY KEY (id),
			KEY idx_visited_at (visited_at),
			KEY idx_platform_date (platform, visited_at),
			KEY idx_product_date (product_id, visited_at),
			KEY idx_visitor (visitor_hash, visited_at)
		) {$charset};";

		$orders = Tables::orders();
		$sql[]  = "CREATE TABLE {$orders} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			platform varchar(50) NOT NULL,
			visit_id bigint(20) unsigned DEFAULT NULL,
			attributed_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			order_total decimal(10,2) DEFAULT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY idx_order (order_id),
			KEY idx_platform_date (platform, attributed_at)
		) {$charset};";

		$scores = Tables::scores();
		$sql[]  = "CREATE TABLE {$scores} (
			product_id bigint(20) unsigned NOT NULL,
			total_score tinyint(3) unsigned NOT NULL DEFAULT 0,
			title_score tinyint(3) unsigned NOT NULL DEFAULT 0,
			description_score tinyint(3) unsigned NOT NULL DEFAULT 0,
			image_score tinyint(3) unsigned NOT NULL DEFAULT 0,
			brand_score tinyint(3) unsigned NOT NULL DEFAULT 0,
			category_score tinyint(3) unsigned NOT NULL DEFAULT 0,
			attributes_score tinyint(3) unsigned NOT NULL DEFAULT 0,
			price_score tinyint(3) unsigned NOT NULL DEFAULT 0,
			identifier_score tinyint(3) unsigned NOT NULL DEFAULT 0,
			rating_score tinyint(3) unsigned NOT NULL DEFAULT 0,
			policy_score tinyint(3) unsigned NOT NULL DEFAULT 0,
			issues longtext DEFAULT NULL,
			calculated_at datetime NOT NULL,
			PRIMARY KEY (product_id),
			KEY idx_score (total_score),
			KEY idx_calculated (calculated_at)
		) {$charset};";

		$endpoint_log = Tables::endpoint_log();
		$sql[]        = "CREATE TABLE {$endpoint_log} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			requested_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			endpoint varchar(255) NOT NULL,
			agent_identifier varchar(255) DEFAULT NULL,
			ip_hash varchar(64) NOT NULL,
			user_agent varchar(512) DEFAULT NULL,
			query_params longtext DEFAULT NULL,
			PRIMARY KEY (id),
			KEY idx_endpoint_date (endpoint, requested_at)
		) {$charset};";

		$audits = Tables::audits();
		$sql[]  = "CREATE TABLE {$audits} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			run_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			results longtext NOT NULL,
			overall_status varchar(20) NOT NULL,
			PRIMARY KEY (id),
			KEY idx_run_at (run_at)
		) {$charset};";

		foreach ( $sql as $query ) {
			dbDelta( $query );
		}
	}
}
