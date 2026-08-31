<?php
/**
 * Versioned schema migrations using dbDelta.
 *
 * The schema version is recorded only after every expected table has been
 * verified to exist, so a failed CREATE (restricted DB user, strict-mode
 * index errors) leaves the version behind and the migrator retries instead
 * of reporting success over an empty database.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Database;

defined( 'ABSPATH' ) || exit;

class Migrator {

	public const VERSION_OPTION = 'blazeaid_db_version';
	public const TARGET_VERSION = 1;

	/**
	 * Transient set after a failed attempt so a broken database is retried
	 * every few minutes rather than on every request. Holds the wpdb error
	 * and the missing tables for the admin notice.
	 */
	public const RETRY_TRANSIENT = 'blazeaid_db_retry';

	/** Seconds between attempts while tables cannot be created. */
	public const RETRY_INTERVAL = 5 * MINUTE_IN_SECONDS;

	/**
	 * Per-request cache of the missing-table check, keyed by table prefix so
	 * switch_to_blog() never reuses another site's answer.
	 *
	 * @var array<string, string[]>
	 */
	private static array $missing_cache = [];

	/**
	 * True when the recorded schema version is at the target.
	 */
	public function is_current(): bool {
		return (int) get_option( self::VERSION_OPTION, 0 ) >= self::TARGET_VERSION;
	}

	/**
	 * Run the migration when it is needed: the version option is behind
	 * (never installed, activated before WooCommerce, a future schema bump
	 * applied by plugin update, or an earlier attempt that could not create
	 * the tables), or - when $verify_tables is set - any expected table is
	 * missing (site cloned without custom tables, a multisite subsite, a
	 * table dropped by hand).
	 *
	 * The version compare is a single autoloaded option read, so the
	 * $verify_tables = false form is cheap enough for every request; the
	 * table check costs one SHOW TABLES per request and belongs on admin_init.
	 *
	 * @param bool $verify_tables Also check that every table exists.
	 * @return bool True when the schema is complete after this call.
	 */
	public function maybe_run( bool $verify_tables = true ): bool {
		if ( $this->is_current() ) {
			if ( ! $verify_tables ) {
				return true;
			}
			if ( [] === $this->missing_tables() ) {
				return true;
			}
		}

		if ( false !== get_transient( self::RETRY_TRANSIENT ) ) {
			// A recent attempt failed; do not hammer a database that cannot create tables.
			return false;
		}

		return $this->run();
	}

	/**
	 * Apply the schema and record the version once every table is present.
	 *
	 * dbDelta is idempotent, so this is safe to call from activation, from
	 * admin_init, per site under switch_to_blog(), and again after a failure.
	 *
	 * @return bool True when every expected table exists afterwards.
	 */
	public function run(): bool {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$wpdb->last_error = '';
		$this->migrate_v1();
		$error = (string) $wpdb->last_error;

		$missing = $this->missing_tables( true );

		if ( [] === $missing ) {
			update_option( self::VERSION_OPTION, self::TARGET_VERSION );
			delete_transient( self::RETRY_TRANSIENT );
			return true;
		}

		set_transient(
			self::RETRY_TRANSIENT,
			[
				'error'   => $error,
				'missing' => $missing,
				'at'      => time(),
			],
			self::RETRY_INTERVAL
		);

		return false;
	}

	/**
	 * Check if migrations are needed (for admin notices, etc.).
	 */
	public function needs_migration(): bool {
		return ! $this->is_current() || [] !== $this->missing_tables();
	}

	/**
	 * Expected tables that do not exist for the current site prefix. One
	 * SHOW TABLES per request per prefix; pass $refresh after a schema change.
	 *
	 * @param bool $refresh Ignore the per-request cache.
	 * @return string[] Fully prefixed table names.
	 */
	public function missing_tables( bool $refresh = false ): array {
		global $wpdb;

		$prefix = (string) $wpdb->prefix;
		if ( ! $refresh && isset( self::$missing_cache[ $prefix ] ) ) {
			return self::$missing_cache[ $prefix ];
		}

		$like     = $wpdb->esc_like( $prefix . 'blazeaid_' ) . '%';
		$existing = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = array_map( 'strtolower', array_map( 'strval', is_array( $existing ) ? $existing : [] ) );

		$missing = [];
		foreach ( Tables::all() as $table ) {
			if ( ! in_array( strtolower( $table ), $existing, true ) ) {
				$missing[] = $table;
			}
		}

		self::$missing_cache[ $prefix ] = $missing;
		return $missing;
	}

	/**
	 * Details of the last failed attempt, for the admin notice.
	 *
	 * @return array{error: string, missing: string[], at: int}|null
	 */
	public function last_failure(): ?array {
		$failure = get_transient( self::RETRY_TRANSIENT );
		if ( ! is_array( $failure ) ) {
			return null;
		}
		return [
			'error'   => isset( $failure['error'] ) && is_string( $failure['error'] ) ? $failure['error'] : '',
			'missing' => isset( $failure['missing'] ) && is_array( $failure['missing'] ) ? array_map( 'strval', $failure['missing'] ) : [],
			'at'      => isset( $failure['at'] ) ? (int) $failure['at'] : 0,
		];
	}

	/**
	 * Forget the per-request table cache (tests, and after DROP TABLE).
	 */
	public static function reset_cache(): void {
		self::$missing_cache = [];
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
