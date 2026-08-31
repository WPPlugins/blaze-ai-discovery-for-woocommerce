<?php
/**
 * Serves /llms.txt via WordPress rewrite rules.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\LlmsTxt;

defined( 'ABSPATH' ) || exit;

class LlmsTxtRewriter {

	/** Regex key of the rule in $wp_rewrite->extra_rules_top. */
	public const RULE_REGEX = '^llms\.txt$';

	/** Query string the rule rewrites to. */
	public const RULE_TARGET = 'index.php?blazeaid_llms_txt=1';

	/**
	 * Option set by the install flow; the next init adds the rule and then
	 * flushes, so the persisted rules contain it. The activation request
	 * itself cannot do that in general: the plugin file is included after
	 * init has fired, so a flush there runs before the rule exists.
	 *
	 * Consumed by writing 0, never deleted: maybe_flush() reads it on every
	 * request, and a missing option is a SELECT per request on a site
	 * without a persistent object cache, while a present one rides along
	 * with the autoloaded options.
	 */
	public const FLUSH_OPTION = 'blazeaid_flush_rewrite';

	/** init priority of the deferred flush; after every add_rewrite_rule() at the default priority. */
	public const FLUSH_PRIORITY = 99;

	public function register(): void {
		add_action( 'init', [ $this, 'add_rewrite_rule' ] );
		add_action( 'init', [ $this, 'maybe_flush' ], self::FLUSH_PRIORITY );
		add_filter( 'query_vars', [ $this, 'add_query_var' ] );
		add_filter( 'redirect_canonical', [ $this, 'skip_canonical_redirect' ], 10, 2 );
		add_action( 'template_redirect', [ $this, 'serve' ] );
	}

	/**
	 * redirect_canonical: with a trailing-slash permalink structure, core
	 * answers /llms.txt with a 301 to /llms.txt/ before our template_redirect
	 * runs. The file is the canonical URL; serve it at 200 directly.
	 *
	 * @param string|false $redirect_url  Where core wants to send the request.
	 * @param string       $requested_url The URL requested.
	 * @return string|false False for our request (no redirect), else unchanged.
	 */
	public function skip_canonical_redirect( $redirect_url, $requested_url = '' ) {
		if ( get_query_var( 'blazeaid_llms_txt' ) ) {
			return false;
		}

		$path = is_string( $requested_url ) ? (string) wp_parse_url( $requested_url, PHP_URL_PATH ) : '';
		if ( 'llms.txt' === basename( $path ) && '/' !== substr( $path, -1 ) ) {
			return false;
		}

		return $redirect_url;
	}

	public function add_rewrite_rule(): void {
		add_rewrite_rule( self::RULE_REGEX, self::RULE_TARGET, 'top' );
	}

	/**
	 * Take the rule out of the in-memory rewrite object so a flush that
	 * follows (deactivation) persists rules without it.
	 */
	public function remove_rewrite_rule(): void {
		global $wp_rewrite;
		if ( is_object( $wp_rewrite ) && isset( $wp_rewrite->extra_rules_top ) && is_array( $wp_rewrite->extra_rules_top ) ) {
			unset( $wp_rewrite->extra_rules_top[ self::RULE_REGEX ] );
		}
	}

	/**
	 * Ask the next init to flush (after the rule is added). Per site, so it
	 * is the right call under switch_to_blog() too.
	 */
	public static function schedule_flush(): void {
		update_option( self::FLUSH_OPTION, 1 );
	}

	/**
	 * init:99 — consume the flush request: rule first, then a soft flush.
	 */
	public function maybe_flush(): void {
		if ( ! get_option( self::FLUSH_OPTION ) ) {
			return;
		}
		self::consume_flush();
		$this->add_rewrite_rule();
		flush_rewrite_rules( false );
	}

	/**
	 * Single-site activation: add the rule, then flush, in this request, so
	 * /llms.txt answers straight away instead of on the next init.
	 */
	public function flush_now(): void {
		self::consume_flush();
		$this->add_rewrite_rule();
		flush_rewrite_rules();
	}

	/**
	 * Deactivation: the plugin is loaded, so init added the rule; drop it
	 * before flushing or /llms.txt keeps answering with the homepage.
	 */
	public function flush_without_rule(): void {
		$this->remove_rewrite_rule();
		flush_rewrite_rules();
	}

	/**
	 * Deactivation of a site we are switched into (network deactivation):
	 * flush_rewrite_rules() would persist the *current* site's rewrite
	 * structure — $wp_rewrite is not per site — into this one. Drop the
	 * persisted rules instead; core regenerates them, without our rule,
	 * on that site's next request.
	 */
	public function drop_persisted_rules(): void {
		$this->remove_rewrite_rule();
		delete_option( 'rewrite_rules' );
	}

	/** Mark the deferred flush done, keeping the option autoloaded (see FLUSH_OPTION). */
	private static function consume_flush(): void {
		update_option( self::FLUSH_OPTION, 0 );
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
