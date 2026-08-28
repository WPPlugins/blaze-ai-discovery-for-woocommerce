<?php
/**
 * Serves /llms.txt via WordPress rewrite rules.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\LlmsTxt;

defined( 'ABSPATH' ) || exit;

class LlmsTxtRewriter {

	public function register(): void {
		add_action( 'init', [ $this, 'add_rewrite_rule' ] );
		add_filter( 'query_vars', [ $this, 'add_query_var' ] );
		add_action( 'template_redirect', [ $this, 'serve' ] );
	}

	public function add_rewrite_rule(): void {
		add_rewrite_rule( '^llms\.txt$', 'index.php?blazeaid_llms_txt=1', 'top' );
	}

	/**
	 * @param string[] $vars Existing query vars.
	 * @return string[]
	 */
	public function add_query_var( array $vars ): array {
		$vars[] = 'blazeaid_llms_txt';
		return $vars;
	}

	/**
	 * Serve the llms.txt content if requested.
	 */
	public function serve(): void {
		if ( ! get_query_var( 'blazeaid_llms_txt' ) ) {
			return;
		}

		$content = LlmsTxtGenerator::get_cached();

		// Log the request (best-effort; the file is served regardless of whether this succeeds).
		$hash = \BlazeAiDiscovery\Attribution\VisitorIdentifier::hash();
		$caps = apply_filters( 'blazeaid_daily_write_caps', [ 'visits' => 5000, 'endpoint_log' => 2000, 'llms_txt' => 1000 ] );
		// Throttle first: a repeat from the same visitor must not consume the daily cap.
		if (
			\BlazeAiDiscovery\Attribution\WriteGuard::allow( 'llms:' . $hash, MINUTE_IN_SECONDS )
			&& \BlazeAiDiscovery\Attribution\WriteGuard::under_daily_cap( 'llms_txt', (int) $caps['llms_txt'] )
		) {
			global $wpdb;
			$wpdb->insert(
				\BlazeAiDiscovery\Database\Tables::endpoint_log(),
				[
					'requested_at'     => current_time( 'mysql', true ),
					'endpoint'         => 'llms_txt',
					'agent_identifier' => \BlazeAiDiscovery\Attribution\Platforms::classify_bot_ua(
						isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''
					),
					'ip_hash'          => $hash,
					'user_agent'       => isset( $_SERVER['HTTP_USER_AGENT'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 512 ) : null,
				],
				[ '%s', '%s', '%s', '%s', '%s' ]
			);
		}

		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}
