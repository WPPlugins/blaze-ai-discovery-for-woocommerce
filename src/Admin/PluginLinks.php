<?php
/**
 * Plugin list table links — action links and row meta on wp-admin plugins.php.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Admin;

defined( 'ABSPATH' ) || exit;

class PluginLinks {

	public function register(): void {
		add_filter( 'plugin_action_links_' . BLAZEAID_BASENAME, [ __CLASS__, 'action_links' ] );
		add_filter( 'plugin_row_meta', [ __CLASS__, 'row_meta' ], 10, 2 );
	}

	/**
	 * Prepend Dashboard + AI Visibility links ahead of the existing (e.g.
	 * Deactivate) action links on our row in the plugins list table.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public static function action_links( array $links ): array {
		$dashboard_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=blazeaid' ) ),
			esc_html__( 'Dashboard', 'blaze-ai-discovery-for-woocommerce' )
		);

		$visibility_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=blazeaid-visibility' ) ),
			esc_html__( 'AI Visibility', 'blaze-ai-discovery-for-woocommerce' )
		);

		return array_merge( [ $dashboard_link, $visibility_link ], $links );
	}

	/**
	 * Append Plugin page / Docs & FAQ / Support links to our row only —
	 * plugin_row_meta fires for every installed plugin.
	 *
	 * @param array  $links Existing row meta links.
	 * @param string $file  Plugin basename the filter is firing for.
	 * @return array
	 */
	public static function row_meta( array $links, string $file ): array {
		if ( BLAZEAID_BASENAME !== $file ) {
			return $links;
		}

		/**
		 * Filters the URL used for the plugin's "Plugin page" row-meta link.
		 *
		 * @param string $url Defaults to BLAZEAID_PLUGIN_PAGE_URL.
		 */
		$plugin_page_url = apply_filters( 'blazeaid_plugin_page_url', BLAZEAID_PLUGIN_PAGE_URL );

		$links[] = self::external_link(
			$plugin_page_url,
			esc_html__( 'Plugin page', 'blaze-ai-discovery-for-woocommerce' )
		);
		$links[] = self::external_link(
			'https://blazecommerce.io/faq/store-invisible-to-chatgpt/',
			esc_html__( 'Docs & FAQ', 'blaze-ai-discovery-for-woocommerce' )
		);
		$links[] = self::external_link(
			'https://wordpress.org/support/plugin/blaze-ai-discovery-for-woocommerce/',
			esc_html__( 'Support', 'blaze-ai-discovery-for-woocommerce' )
		);

		return $links;
	}

	/**
	 * Build one external row-meta link.
	 *
	 * @param string $url            Target URL.
	 * @param string $escaped_label  Already-escaped (esc_html__) link text.
	 * @return string
	 */
	private static function external_link( string $url, string $escaped_label ): string {
		return sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( $url ),
			$escaped_label
		);
	}
}
