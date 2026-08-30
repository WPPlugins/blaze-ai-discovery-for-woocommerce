<?php
/**
 * Onboarding module — activation redirect and the onboarding REST route.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Onboarding;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;
use BlazeAiDiscovery\Scoring\BatchScorer;

class OnboardingModule implements ModuleInterface {

	private Container $container;

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		$controller = new \BlazeAiDiscovery\Rest\OnboardingController();
		$controller->register();

		if ( is_admin() ) {
			add_action( 'admin_init', [ $this, 'maybe_redirect' ] );
			add_action( 'admin_init', [ $this, 'maybe_record_install_date' ] );
			add_action( 'admin_init', [ $this, 'maybe_bootstrap_scoring' ] );
		}
	}

	public function boot(): void {}

	/**
	 * Send the activating user to the dashboard once, right after
	 * activation. The transient is deleted whether or not the user can see
	 * the page, so a second admin never inherits the redirect.
	 */
	public function maybe_redirect(): void {
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( ! Onboarding::consume_redirect( current_user_can( 'manage_woocommerce' ) ) ) {
			return;
		}
		$this->redirect( admin_url( Onboarding::REDIRECT_PAGE ) );
	}

	/**
	 * Stores that upgraded from a version without the install date get it
	 * on their first admin request, so the dashboard can say when tracking
	 * started. A no-op once the option exists.
	 */
	public function maybe_record_install_date(): void {
		Onboarding::ensure_installed_at();
	}

	/**
	 * First background scoring run for stores that never had one: installs
	 * activated before this build (catch-up, once per install — the
	 * bootstrapped option is written whatever the outcome) and activations
	 * that ran without Action Scheduler (the fallback flag, retried until it
	 * exists). The option reads come first so the steady state is two cached
	 * get_option() calls per admin request.
	 */
	public function maybe_bootstrap_scoring(): void {
		if ( get_option( Onboarding::NEEDS_FIRST_SCORING_OPTION ) ) {
			if ( current_user_can( 'manage_woocommerce' ) ) {
				Onboarding::schedule_first_scoring();
			}
			return;
		}
		if ( false !== get_option( Onboarding::SCORING_BOOTSTRAPPED_OPTION ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$progress = BatchScorer::get_progress();
		if ( ! is_array( $progress ) || 'running' !== ( $progress['status'] ?? '' ) ) {
			Onboarding::schedule_first_scoring();
		}
		update_option( Onboarding::SCORING_BOOTSTRAPPED_OPTION, BLAZEAID_VERSION, false );
	}

	/**
	 * Seam for tests.
	 */
	protected function redirect( string $url ): void {
		wp_safe_redirect( $url );
		exit;
	}
}
