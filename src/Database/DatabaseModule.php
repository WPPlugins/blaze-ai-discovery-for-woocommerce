<?php
/**
 * Database module — owns schema self-repair and retention scheduling.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Database;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

class DatabaseModule implements ModuleInterface {

	private Container $container;
	private RetentionCleanup $cleanup;
	private Migrator $migrator;

	public function __construct( Container $container ) {
		$this->container = $container;
		$this->cleanup   = new RetentionCleanup();
		$this->migrator  = new Migrator();
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		$this->cleanup->register();

		// Every request (cron, REST, front end): one autoloaded option read.
		// A site whose schema was never installed - activated before
		// WooCommerce, cloned without custom tables, a DB user that could not
		// CREATE at activation - repairs itself here instead of failing every
		// insert silently until someone reactivates the plugin.
		$this->migrator->maybe_run( false );

		add_action( 'admin_init', [ $this, 'maybe_migrate' ], 5 );
		add_action( 'admin_init', [ $this, 'maybe_schedule' ] );
		add_action( 'admin_notices', [ $this, 'render_schema_notice' ] );
	}

	public function boot(): void {}

	/**
	 * admin_init: the deeper check (SHOW TABLES, once per request) that also
	 * catches a dropped table when the version option says all is well.
	 */
	public function maybe_migrate(): void {
		if ( wp_doing_ajax() ) {
			return;
		}
		$this->migrator->maybe_run( true );
	}

	/**
	 * Schedule the daily retention job once Action Scheduler is available.
	 */
	public function maybe_schedule(): void {
		if ( function_exists( 'as_has_scheduled_action' ) ) {
			$this->cleanup->schedule();
		}
	}

	/**
	 * Tell the store owner which tables are missing and why that usually
	 * happens, instead of a dashboard that silently never fills.
	 */
	public function render_schema_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$notice = $this->schema_notice();
		if ( null === $notice ) {
			return;
		}

		echo '<div class="notice notice-error is-dismissible"><p>' . wp_kses( $notice, [ 'code' => [], 'strong' => [] ] ) . '</p></div>';
	}

	/**
	 * The schema notice text (HTML with code/strong only), or null when the
	 * schema is complete.
	 */
	public function schema_notice(): ?string {
		$missing = $this->migrator->missing_tables();
		if ( [] === $missing && $this->migrator->is_current() ) {
			return null;
		}

		$failure = $this->migrator->last_failure();
		if ( [] === $missing && null !== $failure ) {
			$missing = $failure['missing'];
		}

		$tables = implode(
			', ',
			array_map(
				static function ( string $table ): string {
					return '<code>' . esc_html( $table ) . '</code>';
				},
				$missing
			)
		);

		$text = sprintf(
			/* translators: %s: comma-separated list of database table names. */
			esc_html__( 'Blaze AI Discovery could not create its database tables: %s. The database user WordPress connects with usually lacks the CREATE TABLE privilege; grant it (or ask your host to) and the plugin retries automatically within a few minutes.', 'blaze-ai-discovery-for-woocommerce' ),
			'' === $tables ? esc_html__( 'schema version not recorded', 'blaze-ai-discovery-for-woocommerce' ) : $tables
		);

		if ( null !== $failure && '' !== $failure['error'] ) {
			$text .= ' ' . sprintf(
				/* translators: %s: the last MySQL error message. */
				esc_html__( 'Last database error: %s', 'blaze-ai-discovery-for-woocommerce' ),
				'<code>' . esc_html( $failure['error'] ) . '</code>'
			);
		}

		return '<strong>' . esc_html__( 'Blaze AI Discovery', 'blaze-ai-discovery-for-woocommerce' ) . '</strong> ' . $text;
	}
}
