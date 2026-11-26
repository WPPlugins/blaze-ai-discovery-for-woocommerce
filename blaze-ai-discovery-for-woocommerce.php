<?php
/**
 * Plugin Name: Blaze AI Discovery for WooCommerce
 * Plugin URI:  https://blazecommerce.io/blaze-ai-discovery/
 * Description: Make your WooCommerce store visible to AI shopping agents. Tracks AI-referred traffic, scores product AI-readiness, enhances Schema.org markup, and generates ChatGPT merchant feeds.
 * Version:     1.1.4
 * Author:      Blaze Commerce
 * Author URI:  https://blazecommerce.io
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: blaze-ai-discovery-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * WC requires at least: 8.0
 * WC tested up to: 11.2
 * Requires Plugins: woocommerce
 *
 * @package BlazeAiDiscovery
 */

defined( 'ABSPATH' ) || exit;

define( 'BLAZEAID_VERSION', '1.1.4' );
define( 'BLAZEAID_FILE', __FILE__ );
define( 'BLAZEAID_PATH', plugin_dir_path( __FILE__ ) );
define( 'BLAZEAID_URL', plugin_dir_url( __FILE__ ) );
define( 'BLAZEAID_BASENAME', plugin_basename( __FILE__ ) );
define( 'BLAZEAID_PLUGIN_PAGE_URL', 'https://blazecommerce.io/blaze-ai-discovery/' );

/**
 * Autoloader.
 */
if ( file_exists( BLAZEAID_PATH . 'vendor/autoload.php' ) ) {
	require_once BLAZEAID_PATH . 'vendor/autoload.php';
}

require_once BLAZEAID_PATH . 'src/Support/track-request.php';

/**
 * ALTCHA hooks its interceptor at init:1 and would block our anonymous
 * sendBeacon POST. Unhook it ONLY for the exact tracking route (method + path),
 * never on a substring match — see docs/security/2026-08-28-security-review-v1.0.1.md H1.
 */
if ( blazeaid_current_request_is_track() ) {
	add_action( 'init', static function () {
		remove_action( 'init', 'altcha_interceptor', 1 );
	}, 0 );
}

/**
 * Check requirements before booting.
 */
function blazeaid_check_requirements(): bool {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', static function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Blaze AI Discovery needs WooCommerce. Install and activate WooCommerce and the setup completes automatically.', 'blaze-ai-discovery-for-woocommerce' )
			);
		} );
		return false;
	}
	return true;
}

/**
 * Boot the plugin.
 */
function blazeaid_boot(): void {
	if ( ! blazeaid_check_requirements() ) {
		return;
	}

	// One autoloaded option compare per request. Out of sync when the plugin
	// was activated before WooCommerce (WP 6.4 has no Requires Plugins gate;
	// WP-CLI and bulk activation run the hooks alphabetically) or updated in
	// place without an activation hook (zip upload, WP.org auto-update):
	// finish the install or run the upgrade on init, once WooCommerce has
	// registered its post types and before our rewrite flush at init:99.
	if ( \BlazeAiDiscovery\Database\Installer::needs_sync() ) {
		add_action( 'init', [ \BlazeAiDiscovery\Database\Installer::class, 'sync' ], 20 );
	}

	$plugin = \BlazeAiDiscovery\Plugin::get_instance();
	$plugin->init();
}
add_action( 'plugins_loaded', 'blazeaid_boot' );

/**
 * Whether the Composer autoloader shipped (a GitHub "Download ZIP" install
 * has none); the lifecycle hooks must not fatal without it.
 */
function blazeaid_autoload(): bool {
	if ( ! file_exists( BLAZEAID_PATH . 'vendor/autoload.php' ) ) {
		return false;
	}
	require_once BLAZEAID_PATH . 'vendor/autoload.php';
	return true;
}

/**
 * Activation hook.
 *
 * @param bool $network_wide Activated from the network admin.
 */
function blazeaid_activate( $network_wide = false ): void {
	if ( ! blazeaid_autoload() ) {
		return;
	}

	if ( ! class_exists( 'WooCommerce' ) ) {
		// Nothing can be installed yet; blazeaid_boot() finishes it when WooCommerce appears.
		\BlazeAiDiscovery\Database\Installer::mark_pending( (bool) $network_wide );
		return;
	}

	// Schema, salts, install date, first audit + scoring, llms.txt rewrite
	// rule then flush - on every site of the network for a network activation.
	\BlazeAiDiscovery\Database\Installer::activate( (bool) $network_wide );

	// Open the dashboard on the next admin load: single activation only,
	// never from the network admin, a bulk activation or WP-CLI.
	$blazeaid_request = [];
	if ( isset( $_REQUEST['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only guard, no state change.
		$blazeaid_request['activate-multi'] = true;
	}
	if ( isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only guard, no state change.
		$blazeaid_request['action'] = sanitize_key( wp_unslash( $_REQUEST['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	if ( \BlazeAiDiscovery\Onboarding\Onboarding::should_redirect( $blazeaid_request, is_network_admin(), defined( 'WP_CLI' ) && WP_CLI ) ) {
		\BlazeAiDiscovery\Onboarding\Onboarding::arm_redirect();
	}
}
register_activation_hook( __FILE__, 'blazeaid_activate' );

/**
 * Deactivation hook: cancel every queued job (all seven hooks plus a group
 * sweep), drop progress transients, flush the rewrite rules without ours.
 *
 * @param bool $network_wide Deactivated from the network admin.
 */
function blazeaid_deactivate( $network_wide = false ): void {
	if ( ! blazeaid_autoload() ) {
		return;
	}
	\BlazeAiDiscovery\Database\Installer::deactivate( (bool) $network_wide );
}
register_deactivation_hook( __FILE__, 'blazeaid_deactivate' );

/**
 * New subsite on a network where the plugin is network-active: install for
 * it (priority 20 - after core and WooCommerce created the site's tables).
 */
add_action( 'wp_initialize_site', static function ( $new_site ) {
	if ( class_exists( \BlazeAiDiscovery\Database\Installer::class ) ) {
		\BlazeAiDiscovery\Database\Installer::on_new_site( $new_site );
	}
}, 20 );

/**
 * Declare HPOS compatibility.
 */
add_action( 'before_woocommerce_init', static function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );
