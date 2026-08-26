<?php
/**
 * Plugin Name: Blaze AI Discovery for WooCommerce
 * Description: Make your WooCommerce store visible to AI shopping agents. Tracks AI-referred traffic, scores product AI-readiness, enhances Schema.org markup, and generates ChatGPT merchant feeds.
 * Version:     1.0.0
 * Author:      Blaze Commerce
 * Author URI:  https://blazecommerce.io
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: blaze-ai-discovery-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * WC requires at least: 8.0
 * WC tested up to: 11.0
 * Requires Plugins: woocommerce
 *
 * @package BlazeAiDiscovery
 */

defined( 'ABSPATH' ) || exit;

define( 'BLAZEAID_VERSION', '1.0.0' );
define( 'BLAZEAID_FILE', __FILE__ );
define( 'BLAZEAID_PATH', plugin_dir_path( __FILE__ ) );
define( 'BLAZEAID_URL', plugin_dir_url( __FILE__ ) );
define( 'BLAZEAID_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Autoloader.
 */
if ( file_exists( BLAZEAID_PATH . 'vendor/autoload.php' ) ) {
	require_once BLAZEAID_PATH . 'vendor/autoload.php';
}

/**
 * Bypass ALTCHA CAPTCHA for our public tracking endpoint.
 *
 * ALTCHA registers its interceptor at init:1 during plugin file inclusion.
 * Our tracking endpoint is a sendBeacon from anonymous visitors where CAPTCHA
 * is impossible. We remove ALTCHA's interceptor before it fires, only for
 * requests to our tracking endpoint. Our payload signature provides CSRF
 * protection instead.
 */
if ( isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), 'blazeaid/v1/track' ) ) {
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
				esc_html__( 'WooCommerce AI Discovery requires WooCommerce to be installed and active.', 'blaze-ai-discovery-for-woocommerce' )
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

	$plugin = \BlazeAiDiscovery\Plugin::get_instance();
	$plugin->init();
}
add_action( 'plugins_loaded', 'blazeaid_boot' );

/**
 * Activation hook.
 */
function blazeaid_activate(): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	require_once BLAZEAID_PATH . 'vendor/autoload.php';

	$migrator = new \BlazeAiDiscovery\Database\Migrator();
	$migrator->run();

	// Generate payload signature salt.
	if ( ! get_option( 'blazeaid_payload_salt' ) ) {
		update_option( 'blazeaid_payload_salt', wp_generate_password( 64, true, true ) );
	}

	// Generate visitor identification salt.
	if ( ! get_option( 'blazeaid_visitor_salt' ) ) {
		update_option( 'blazeaid_visitor_salt', wp_generate_password( 64, true, true ) );
	}

	// Flag to run activation audit on next admin load.
	update_option( 'blazeaid_needs_activation_audit', true );

	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'blazeaid_activate' );

/**
 * Deactivation hook.
 */
function blazeaid_deactivate(): void {
	// Unschedule Action Scheduler jobs.
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'blazeaid_retention_cleanup' );
		as_unschedule_all_actions( 'blazeaid_batch_score' );
		as_unschedule_all_actions( 'blazeaid_feed_refresh' );
	}

	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'blazeaid_deactivate' );

/**
 * Declare HPOS compatibility.
 */
add_action( 'before_woocommerce_init', static function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );
