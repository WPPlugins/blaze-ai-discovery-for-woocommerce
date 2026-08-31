<?php
/**
 * Per-site install, deferred install and deactivation routines.
 *
 * The activation hook fires once, in one request, for one site; this class
 * turns that into something that works on multisite (every site on a
 * network activation, new subsites via wp_initialize_site), when WooCommerce
 * is not there yet (WP 6.4 has no Requires Plugins gate, WP-CLI and bulk
 * activation order the hooks alphabetically), and again on deactivation.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Database;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Feed\FeedScheduler;
use BlazeAiDiscovery\LlmsTxt\LlmsTxtRewriter;
use BlazeAiDiscovery\Onboarding\Onboarding;
use BlazeAiDiscovery\Scoring\BatchScorer;

class Installer {

	/**
	 * Set when the plugin was activated without WooCommerce; consumed on the
	 * first request where WooCommerce is loaded (see Installer::complete_pending).
	 */
	public const PENDING_OPTION = 'blazeaid_pending_install';

	/**
	 * Plugin version this site was last installed or upgraded to
	 * (autoloaded). The one option the boot path compares on every request:
	 * while it equals BLAZEAID_VERSION nothing else is read; when it differs
	 * — a zip or WP.org update (no activation hook runs), or an activation
	 * that had to wait for WooCommerce — sync() finishes the install or
	 * runs the upgrade steps on the next init and records the version.
	 */
	public const VERSION_OPTION = 'blazeaid_version';

	/** Action Scheduler group every job of this plugin is queued under. */
	public const GROUP = 'blazeaid';

	/**
	 * Every Action Scheduler hook this plugin schedules. Deactivation and
	 * uninstall cancel all of them explicitly and then sweep the group; the
	 * healthcheck was missing from the deactivation list before 1.1.3 and
	 * kept running every ten minutes on deactivated stores.
	 */
	public const HOOKS = [
		'blazeaid_retention_cleanup',
		'blazeaid_batch_score',
		'blazeaid_batch_score_healthcheck',
		'blazeaid_feed_refresh',
		'blazeaid_run_audit',
		'blazeaid_visibility_monthly',
		'blazeaid_visibility_refresh',
	];

	/**
	 * Activation entry point (WooCommerce present).
	 *
	 * @param bool $network_wide Activated from the network admin.
	 */
	public static function activate( bool $network_wide ): void {
		if ( $network_wide && is_multisite() ) {
			self::for_each_site(
				static function (): void {
					self::install_site();
				}
			);
			return;
		}

		self::install_site( true );
	}

	/**
	 * Activation without WooCommerce: remember that the install is owed and
	 * finish it as soon as WooCommerce is loaded (per site on a network).
	 *
	 * @param bool $network_wide Activated from the network admin.
	 */
	public static function mark_pending( bool $network_wide ): void {
		if ( $network_wide && is_multisite() ) {
			self::for_each_site(
				static function (): void {
					self::mark_site_pending();
				}
			);
			return;
		}

		self::mark_site_pending();
	}

	/**
	 * Flag the install as owed and take the version out of sync, so the
	 * boot path (which reads only the version) looks at the flag.
	 */
	private static function mark_site_pending(): void {
		update_option( self::PENDING_OPTION, 1 );
		delete_option( self::VERSION_OPTION );
	}

	/**
	 * True when this site still owes its install.
	 */
	public static function is_pending(): bool {
		return (bool) get_option( self::PENDING_OPTION );
	}

	/**
	 * Whether the recorded version differs from the running one: one
	 * autoloaded option read, the only per-request cost of the lifecycle.
	 */
	public static function needs_sync(): bool {
		return (string) get_option( self::VERSION_OPTION, '' ) !== BLAZEAID_VERSION;
	}

	/**
	 * Bring this site up to the running version. Hooked on init (after
	 * WooCommerce registered its post types, so the first scoring run counts
	 * products correctly) when needs_sync() said so: a pending install is
	 * finished; otherwise the plugin was updated without its activation
	 * hook (zip upload, WP.org auto-update), so the upgrade steps run.
	 */
	public static function sync(): void {
		if ( ! self::needs_sync() ) {
			return;
		}
		if ( self::is_pending() ) {
			self::install_site();
			return;
		}
		self::upgrade();
	}

	/**
	 * Finish an install that activation could not do because WooCommerce was
	 * missing.
	 */
	public static function complete_pending(): void {
		if ( ! self::is_pending() ) {
			return;
		}
		self::install_site();
	}

	/**
	 * A version change without an activation hook (plugin updated in
	 * place): repair the schema if needed, queue the rewrite flush so the
	 * llms.txt rule is persisted on this request's init (a 1.1.2 site
	 * updated by zip had no rule and answered 404 until reactivation),
	 * make sure the recurring jobs exist, and record the version.
	 * Idempotent; safe under switch_to_blog().
	 */
	public static function upgrade(): void {
		( new Migrator() )->maybe_run( true );

		if ( function_exists( 'as_has_scheduled_action' ) && function_exists( 'as_schedule_recurring_action' ) ) {
			try {
				( new RetentionCleanup() )->schedule();
				( new FeedScheduler() )->schedule();
			} catch ( \Throwable $e ) {
				unset( $e ); // A broken Action Scheduler store: the admin_init schedulers retry.
			}
		}

		LlmsTxtRewriter::schedule_flush();
		update_option( self::VERSION_OPTION, BLAZEAID_VERSION );
	}

	/**
	 * Everything one site needs: schema, salts, install date, the first
	 * audit and scoring run, and the llms.txt rewrite rule.
	 *
	 * Idempotent: the migrator is version-gated and verifies its tables,
	 * salts and the install date are kept, and the schedulers skip pending
	 * or finished work.
	 *
	 * @param bool $flush_rewrite_now Add the rewrite rule and flush in this
	 *                                request (single-site activation). Otherwise
	 *                                the flush is queued for the next init, which
	 *                                is the only correct option under
	 *                                switch_to_blog() or before init has run.
	 * @return bool True when the schema is complete.
	 */
	public static function install_site( bool $flush_rewrite_now = false ): bool {
		delete_option( self::PENDING_OPTION );

		$schema_ok = ( new Migrator() )->run();

		if ( ! get_option( 'blazeaid_payload_salt' ) ) {
			update_option( 'blazeaid_payload_salt', wp_generate_password( 64, true, true ) );
		}
		if ( ! get_option( 'blazeaid_visitor_salt' ) ) {
			update_option( 'blazeaid_visitor_salt', wp_generate_password( 64, true, true ) );
		}

		Onboarding::ensure_installed_at();

		try {
			Onboarding::schedule_first_audit();
			Onboarding::schedule_first_scoring();
		} catch ( \Throwable $e ) {
			// A broken Action Scheduler store must not abort activation (or the
			// other sites of a network loop); the admin_init catch-ups retry.
			update_option( 'blazeaid_needs_activation_audit', true );
			update_option( Onboarding::NEEDS_FIRST_SCORING_OPTION, true );
		}

		if ( $flush_rewrite_now ) {
			( new LlmsTxtRewriter() )->flush_now();
		} else {
			LlmsTxtRewriter::schedule_flush();
		}

		update_option( self::VERSION_OPTION, BLAZEAID_VERSION );

		return $schema_ok;
	}

	/**
	 * wp_initialize_site (priority 20, after core and WooCommerce created the
	 * new site's tables): give a new subsite its install when the plugin is
	 * network-active.
	 *
	 * @param \WP_Site|int $site               The new site.
	 * @param bool|null    $woocommerce_loaded Seam for tests; null = detect.
	 */
	public static function on_new_site( $site, ?bool $woocommerce_loaded = null ): void {
		if ( ! self::is_network_active() ) {
			return;
		}

		$blog_id = is_object( $site ) && isset( $site->blog_id ) ? (int) $site->blog_id : (int) $site;
		if ( $blog_id <= 0 ) {
			return;
		}

		if ( null === $woocommerce_loaded ) {
			$woocommerce_loaded = class_exists( 'WooCommerce' );
		}

		switch_to_blog( $blog_id );
		try {
			if ( $woocommerce_loaded ) {
				self::install_site();
			} else {
				self::mark_site_pending();
			}
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Deactivation entry point.
	 *
	 * @param bool $network_wide Deactivated from the network admin.
	 */
	public static function deactivate( bool $network_wide ): void {
		if ( $network_wide && is_multisite() ) {
			self::for_each_site(
				static function (): void {
					self::deactivate_site( false );
				}
			);
			return;
		}

		self::deactivate_site( true );
	}

	/**
	 * Cancel every queued job, drop the progress transients and take the
	 * llms.txt rule out of the persisted rewrite rules.
	 *
	 * @param bool $flush_now Flush the rewrite rules in this request. Only
	 *                        right for the current, non-switched site:
	 *                        $wp_rewrite is not per site, so a flush under
	 *                        switch_to_blog() would persist the main site's
	 *                        permalink structure into the subsite. Otherwise
	 *                        the persisted rules are dropped and core
	 *                        regenerates them on that site's next request.
	 */
	public static function deactivate_site( bool $flush_now = true ): void {
		self::unschedule_all();
		delete_transient( BatchScorer::PROGRESS_KEY );
		delete_transient( 'blazeaid_visibility_sched' );
		delete_option( LlmsTxtRewriter::FLUSH_OPTION );

		$rewriter = new LlmsTxtRewriter();
		if ( $flush_now ) {
			$rewriter->flush_without_rule();
		} else {
			$rewriter->drop_persisted_rules();
		}
	}

	/**
	 * Cancel every pending action of this plugin: each known hook by name,
	 * then the whole group so nothing queued under it survives either way.
	 */
	public static function unschedule_all(): void {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}

		try {
			foreach ( self::HOOKS as $hook ) {
				as_unschedule_all_actions( $hook );
			}
			as_unschedule_all_actions( '', [], self::GROUP );
		} catch ( \Throwable $e ) {
			// Action Scheduler tables gone: nothing left to cancel.
			unset( $e );
		}
	}

	/**
	 * True when the plugin is active for the whole network.
	 */
	public static function is_network_active(): bool {
		if ( ! is_multisite() ) {
			return false;
		}
		$plugins = get_site_option( 'active_sitewide_plugins' );
		return is_array( $plugins ) && isset( $plugins[ BLAZEAID_BASENAME ] );
	}

	/**
	 * Run $callback on every (non-deleted) site of the network, switched in.
	 *
	 * @param callable $callback Receives no arguments; runs under switch_to_blog().
	 */
	public static function for_each_site( callable $callback ): void {
		$site_ids = get_sites(
			[
				'fields'  => 'ids',
				'number'  => 0,
				'deleted' => 0,
			]
		);

		foreach ( (array) $site_ids as $blog_id ) {
			switch_to_blog( (int) $blog_id );
			try {
				$callback();
			} finally {
				restore_current_blog();
			}
		}
	}
}
