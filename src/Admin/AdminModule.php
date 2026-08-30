<?php
/**
 * Admin module — WP admin integration.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Admin;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

class AdminModule implements ModuleInterface {

	/** Core handle build/index.js depends on; WordPress registers it from 6.6. */
	public const JSX_RUNTIME_HANDLE = 'react-jsx-runtime';

	/** Version of the bundled react/jsx-runtime (build/react-jsx-runtime.js). */
	public const JSX_RUNTIME_VERSION = '18.3.1';

	private Container $container;

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		// REST endpoints must register on ALL requests (REST is not admin context).
		$attribution_controller = new \BlazeAiDiscovery\Rest\AttributionController();
		$attribution_controller->register();

		// Admin-only hooks.
		if ( is_admin() ) {
			add_action( 'admin_menu', [ $this, 'register_menu' ] );
			add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );

			$meta_box = new ProductMetaBox();
			$meta_box->register();

			$privacy_policy = new PrivacyPolicy();
			$privacy_policy->register();

			$plugin_links = new PluginLinks();
			$plugin_links->register();
		}
	}

	public function boot(): void {
		// Nothing to boot.
	}

	public function register_menu(): void {
		add_menu_page(
			__( 'AI Discovery', 'blaze-ai-discovery-for-woocommerce' ),
			__( 'AI Discovery', 'blaze-ai-discovery-for-woocommerce' ),
			'manage_woocommerce',
			'blazeaid',
			[ $this, 'render_dashboard' ],
			'dashicons-visibility',
			58 // After WooCommerce.
		);

		add_submenu_page(
			'blazeaid',
			__( 'Dashboard', 'blaze-ai-discovery-for-woocommerce' ),
			__( 'Dashboard', 'blaze-ai-discovery-for-woocommerce' ),
			'manage_woocommerce',
			'blazeaid',
			[ $this, 'render_dashboard' ]
		);

		add_submenu_page(
			'blazeaid',
			__( 'Store Audit', 'blaze-ai-discovery-for-woocommerce' ),
			__( 'Store Audit', 'blaze-ai-discovery-for-woocommerce' ),
			'manage_woocommerce',
			'blazeaid-audit',
			[ $this, 'render_dashboard' ]
		);

		add_submenu_page(
			'blazeaid',
			__( 'AI Visibility', 'blaze-ai-discovery-for-woocommerce' ),
			__( 'AI Visibility', 'blaze-ai-discovery-for-woocommerce' ),
			'manage_woocommerce',
			'blazeaid-visibility',
			[ $this, 'render_dashboard' ]
		);

		add_submenu_page(
			'blazeaid',
			__( 'Products', 'blaze-ai-discovery-for-woocommerce' ),
			__( 'Products', 'blaze-ai-discovery-for-woocommerce' ),
			'manage_woocommerce',
			'blazeaid-products',
			[ $this, 'render_dashboard' ]
		);

		add_submenu_page(
			'blazeaid',
			__( 'ChatGPT Feed', 'blaze-ai-discovery-for-woocommerce' ),
			__( 'ChatGPT Feed', 'blaze-ai-discovery-for-woocommerce' ),
			'manage_woocommerce',
			'blazeaid-feed',
			[ $this, 'render_dashboard' ]
		);
	}

	public function render_dashboard(): void {
		echo '<div id="blazeaid-root"></div>';
	}

	/**
	 * Enqueue admin JS and CSS only on our pages.
	 *
	 * @param string $hook_suffix The current admin page hook.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, 'blazeaid' ) ) {
			return;
		}

		$this->register_jsx_runtime();

		$asset_file = BLAZEAID_PATH . 'build/index.asset.php';

		if ( file_exists( $asset_file ) ) {
			$asset = require $asset_file;
		} else {
			// Fallback for development before build runs.
			$asset = [
				'dependencies' => [ 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ],
				'version'      => BLAZEAID_VERSION,
			];
		}

		wp_enqueue_script(
			'blazeaid-admin',
			BLAZEAID_URL . 'build/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		if ( file_exists( BLAZEAID_PATH . 'build/index.css' ) ) {
			wp_enqueue_style(
				'blazeaid-admin',
				BLAZEAID_URL . 'build/index.css',
				[ 'wp-components' ],
				$asset['version']
			);
		}

		// Determine current page for React routing.
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : 'blazeaid'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		wp_localize_script(
			'blazeaid-admin',
			'blazeaid',
			[
				'restUrl'       => esc_url_raw( rest_url( 'blazeaid/v1' ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'version'       => BLAZEAID_VERSION,
				'currentPage'   => $page,
				'currency'      => get_woocommerce_currency(),
				'consent'       => \BlazeAiDiscovery\Cloud\Consent::state(),
				'onboarding'    => \BlazeAiDiscovery\Onboarding\Onboarding::state(),
				'installedAt'   => \BlazeAiDiscovery\Onboarding\Onboarding::installed_at(),
				'privacyUrl'    => \BlazeAiDiscovery\Onboarding\Onboarding::PRIVACY_URL,
				'disclosureUrl' => esc_url_raw( \BlazeAiDiscovery\Onboarding\Onboarding::disclosure_url() ),
			]
		);
	}

	/**
	 * build/index.js lists the `react-jsx-runtime` core handle as a
	 * dependency (the JSX transform @wordpress/scripts uses), and WordPress
	 * only registers that handle from 6.6. On 6.4 and 6.5 a script with a
	 * missing dependency is silently never printed, so the admin pages came
	 * up blank. Register a bundled copy of react/jsx-runtime under the same
	 * handle — and the same global, window.ReactJSXRuntime — when core has
	 * not; on 6.6+ core's own handle is left alone.
	 *
	 * @return bool True when this plugin registered the handle.
	 */
	public function register_jsx_runtime(): bool {
		if ( wp_script_is( self::JSX_RUNTIME_HANDLE, 'registered' ) ) {
			return false;
		}

		$asset_file = BLAZEAID_PATH . 'build/react-jsx-runtime.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : [];
		if ( ! is_array( $asset ) ) {
			$asset = [];
		}

		wp_register_script(
			self::JSX_RUNTIME_HANDLE,
			BLAZEAID_URL . 'build/react-jsx-runtime.js',
			! empty( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : [ 'react' ],
			! empty( $asset['version'] ) && is_string( $asset['version'] ) ? $asset['version'] : self::JSX_RUNTIME_VERSION,
			true
		);

		return true;
	}
}
