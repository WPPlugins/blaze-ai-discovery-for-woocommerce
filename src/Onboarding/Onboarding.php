<?php
/**
 * First-run onboarding state: activation redirect guard, the once-per-version
 * cloud-checks modal and the one-time post-audit reminder.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Onboarding;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Audit\AuditModule;
use BlazeAiDiscovery\Scoring\BatchScorer;
use BlazeAiDiscovery\Scoring\ScoreStore;

class Onboarding {

	/** Option holding the modal / reminder state. Removed on uninstall. */
	public const OPTION = 'blazeaid_onboarding';

	/**
	 * Option holding the UTC datetime AI-traffic tracking started: activation
	 * for new installs, the first admin request after upgrading for stores
	 * that predate the option. Removed on uninstall.
	 */
	public const INSTALLED_AT_OPTION = 'blazeaid_installed_at';

	/**
	 * Option stamped with the plugin version once the first background
	 * scoring run has been started (or found unnecessary). Its presence stops
	 * the admin_init catch-up from ever running again. Removed on uninstall.
	 */
	public const SCORING_BOOTSTRAPPED_OPTION = 'blazeaid_scoring_bootstrapped';

	/**
	 * Fallback flag when Action Scheduler is missing at activation: the first
	 * scoring run starts on the next admin request where it exists. Removed
	 * on uninstall.
	 */
	public const NEEDS_FIRST_SCORING_OPTION = 'blazeaid_needs_first_scoring';

	/** Short-lived transient set by the activation hook, consumed on the next admin_init. */
	public const REDIRECT_TRANSIENT = 'blazeaid_activation_redirect';

	/** Seconds the activation redirect stays armed. */
	public const REDIRECT_TTL = 60;

	/** Admin page the activation redirect lands on. */
	public const REDIRECT_PAGE = 'admin.php?page=blazeaid';

	/** Privacy policy linked from the modal and the consent card. */
	public const PRIVACY_URL = 'https://blazecommerce.io/privacy-policy/';

	/**
	 * Full External Services disclosure. Filterable via `blazeaid_disclosure_url`
	 * so it can point at the blazecommerce.io page once that exists.
	 */
	public const DISCLOSURE_URL = 'https://wordpress.org/plugins/blaze-ai-discovery-for-woocommerce/#faq';

	public const EVENT_MODAL_SHOWN    = 'modal_shown';
	public const EVENT_DISMISSED      = 'dismissed';
	public const EVENT_REMINDER_SHOWN = 'reminder_shown';

	public const EVENTS = [ self::EVENT_MODAL_SHOWN, self::EVENT_DISMISSED, self::EVENT_REMINDER_SHOWN ];

	/**
	 * Whether activation should arm the dashboard redirect. Pure so the guard
	 * is unit-testable: never on a network-admin activation, never from
	 * WP-CLI, never during a bulk activation (WP signals it with the
	 * `activate-multi` query var or `action=activate-selected`).
	 *
	 * @param array $request The request superglobal ($_REQUEST) or a subset with the same keys.
	 * @param bool  $is_network is_network_admin().
	 * @param bool  $is_cli     defined( 'WP_CLI' ) && WP_CLI.
	 */
	public static function should_redirect( array $request, bool $is_network, bool $is_cli ): bool {
		if ( $is_network || $is_cli ) {
			return false;
		}
		if ( isset( $request['activate-multi'] ) ) {
			return false;
		}
		$action = isset( $request['action'] ) && is_string( $request['action'] ) ? $request['action'] : '';
		if ( 'activate-selected' === $action ) {
			return false;
		}
		return true;
	}

	public static function arm_redirect(): void {
		set_transient( self::REDIRECT_TRANSIENT, 1, self::REDIRECT_TTL );
	}

	/**
	 * Consume the activation redirect: true (and the transient is gone) when
	 * the caller should send the user to the dashboard.
	 */
	public static function consume_redirect( bool $user_can_manage ): bool {
		if ( ! get_transient( self::REDIRECT_TRANSIENT ) ) {
			return false;
		}
		delete_transient( self::REDIRECT_TRANSIENT );
		return $user_can_manage;
	}

	/**
	 * Queue the first audit straight from activation so the dashboard has a
	 * result within a minute. Never double-enqueues: a pending action wins.
	 * Without Action Scheduler the legacy flag is set and AuditModule enqueues
	 * on the next admin_init.
	 *
	 * @param bool|null $scheduler_available Seam for tests; null = detect.
	 */
	public static function schedule_first_audit( ?bool $scheduler_available = null ): void {
		if ( null === $scheduler_available ) {
			$scheduler_available = function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_has_scheduled_action' );
		}

		if ( ! $scheduler_available ) {
			update_option( 'blazeaid_needs_activation_audit', true );
			return;
		}

		delete_option( 'blazeaid_needs_activation_audit' );
		if ( ! as_has_scheduled_action( AuditModule::AUDIT_HOOK, null, AuditModule::AUDIT_GROUP ) ) {
			as_enqueue_async_action( AuditModule::AUDIT_HOOK, [], AuditModule::AUDIT_GROUP );
		}
	}

	/**
	 * Start scoring the catalog straight from activation so the Products page
	 * never sits on "0 / N products scored" waiting for a click. Nothing
	 * happens when a scoring chunk is already pending or the store has scores.
	 * Without Action Scheduler the fallback flag is set and OnboardingModule
	 * retries on the next admin_init where it exists.
	 *
	 * @param bool|null $scheduler_available Seam for tests; null = detect.
	 * @param int|null  $scored_count        Seam for tests; null = ScoreStore::aggregate().
	 */
	public static function schedule_first_scoring( ?bool $scheduler_available = null, ?int $scored_count = null ): void {
		if ( null === $scheduler_available ) {
			$scheduler_available = function_exists( 'as_enqueue_async_action' )
				&& function_exists( 'as_has_scheduled_action' )
				&& function_exists( 'as_schedule_recurring_action' );
		}

		if ( ! $scheduler_available ) {
			update_option( self::NEEDS_FIRST_SCORING_OPTION, true );
			return;
		}

		delete_option( self::NEEDS_FIRST_SCORING_OPTION );
		if ( as_has_scheduled_action( BatchScorer::HOOK, null, BatchScorer::GROUP ) ) {
			return;
		}

		if ( null === $scored_count ) {
			$scored_count = ScoreStore::aggregate()['scored_products'];
		}
		if ( $scored_count > 0 ) {
			return;
		}

		( new BatchScorer() )->start();
		update_option( self::SCORING_BOOTSTRAPPED_OPTION, BLAZEAID_VERSION, false );
	}

	/**
	 * Record when tracking started, once. Activation calls this for new
	 * installs; OnboardingModule calls it on admin_init so an upgrader gets
	 * the upgrade time (the dashboard says "Tracking since", never "installed").
	 *
	 * @return string UTC MySQL datetime.
	 */
	public static function ensure_installed_at(): string {
		$existing = self::installed_at();
		if ( null !== $existing ) {
			return $existing;
		}
		$now = current_time( 'mysql', true );
		update_option( self::INSTALLED_AT_OPTION, $now, true );
		return $now;
	}

	/**
	 * @return string|null UTC MySQL datetime, null until recorded.
	 */
	public static function installed_at(): ?string {
		$value = get_option( self::INSTALLED_AT_OPTION );
		return is_string( $value ) && '' !== $value ? $value : null;
	}

	/**
	 * @return string The External Services disclosure URL, filtered.
	 */
	public static function disclosure_url(): string {
		/**
		 * Filters the "Full disclosure" link shown in the cloud-checks modal.
		 *
		 * @param string $url Defaults to the WP.org plugin page FAQ.
		 */
		$url = apply_filters( 'blazeaid_disclosure_url', self::DISCLOSURE_URL );
		return is_string( $url ) && '' !== $url ? $url : self::DISCLOSURE_URL;
	}

	/**
	 * @return array{modal_shown_version: string, dismissed_at: string|null, reminder_shown: bool}
	 */
	public static function state(): array {
		$raw = get_option( self::OPTION, [] );
		if ( ! is_array( $raw ) ) {
			$raw = [];
		}
		return [
			'modal_shown_version' => isset( $raw['modal_shown_version'] ) && is_string( $raw['modal_shown_version'] ) ? $raw['modal_shown_version'] : '',
			'dismissed_at'        => isset( $raw['dismissed_at'] ) && is_string( $raw['dismissed_at'] ) ? $raw['dismissed_at'] : null,
			'reminder_shown'      => ! empty( $raw['reminder_shown'] ),
		];
	}

	/**
	 * Apply an onboarding event and persist. `modal_shown` and `dismissed`
	 * both stamp the current plugin version (so the modal is shown once per
	 * version); `dismissed` also records when; `reminder_shown` latches.
	 *
	 * @param string $event   One of self::EVENTS.
	 * @param string $version Plugin version the event happened on.
	 * @return array The new state.
	 */
	public static function record( string $event, string $version ): array {
		$state = self::state();

		switch ( $event ) {
			case self::EVENT_MODAL_SHOWN:
				$state['modal_shown_version'] = $version;
				break;
			case self::EVENT_DISMISSED:
				$state['modal_shown_version'] = $version;
				$state['dismissed_at']        = current_time( 'mysql', true );
				break;
			case self::EVENT_REMINDER_SHOWN:
				$state['reminder_shown'] = true;
				break;
			default:
				return $state;
		}

		update_option( self::OPTION, $state, false );
		return $state;
	}

	/**
	 * The modal shows once per plugin version while cloud checks are off, so
	 * an upgrader who never opted in sees it once after upgrading.
	 */
	public static function should_show_modal( bool $consent_granted, string $version ): bool {
		if ( $consent_granted ) {
			return false;
		}
		return self::state()['modal_shown_version'] !== $version;
	}

	/**
	 * The one-time reminder: consent still off, the modal was dismissed, the
	 * reminder has not been shown, and a first audit result exists.
	 */
	public static function should_show_reminder( bool $consent_granted, bool $has_audit ): bool {
		if ( $consent_granted || ! $has_audit ) {
			return false;
		}
		$state = self::state();
		return null !== $state['dismissed_at'] && ! $state['reminder_shown'];
	}
}
