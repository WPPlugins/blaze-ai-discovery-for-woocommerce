<?php
/**
 * AI platform detection signatures — 4 layers.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class Platforms {

	/**
	 * Layer 1: Referrer domain patterns for JS document.referrer matching.
	 * Key = platform slug, value = array of domain substrings.
	 *
	 * @return array<string, string[]>
	 */
	public static function referrer_patterns(): array {
		return [
			'chatgpt'    => [ 'chatgpt.com', 'chat.openai.com' ],
			'perplexity' => [ 'perplexity.ai' ],
			'copilot'    => [ 'copilot.microsoft.com' ],
			'claude'     => [ 'claude.ai' ],
			'gemini'     => [ 'gemini.google.com' ],
			'grok'       => [ 'grok.com', 'x.com/i/grok' ],
		];
	}

	/**
	 * Layer 2: UTM source values.
	 * Key = platform slug, value = array of utm_source values.
	 *
	 * @return array<string, string[]>
	 */
	public static function utm_sources(): array {
		return [
			'chatgpt'    => [ 'chatgpt.com', 'chatgpt', 'openai' ],
			'perplexity' => [ 'perplexity.ai', 'perplexity' ],
			'copilot'    => [ 'copilot', 'copilot.microsoft.com' ],
			'claude'     => [ 'claude.ai', 'claude' ],
			'gemini'     => [ 'gemini', 'gemini.google.com' ],
			'grok'       => [ 'grok', 'grok.com' ],
		];
	}

	/**
	 * Layer 4: Bot/crawler user-agent substrings for server-side detection.
	 * Key = platform slug, value = array of UA substrings.
	 *
	 * @return array<string, string[]>
	 */
	public static function bot_user_agents(): array {
		return [
			'chatgpt'    => [ 'ChatGPT-User', 'GPTBot' ],
			'perplexity' => [ 'PerplexityBot' ],
			'claude'     => [ 'ClaudeBot', 'Claude-Web' ],
			'google_ai'  => [ 'Google-Extended', 'GoogleOther' ],
			'copilot'    => [ 'bingbot' ],
			'apple'      => [ 'Applebot-Extended' ],
		];
	}

	/**
	 * Build JS-compatible referrer pattern map for inline script.
	 * Returns a flat object: { "chatgpt.com": "chatgpt", "chat.openai.com": "chatgpt", ... }
	 *
	 * @return array<string, string>
	 */
	public static function js_referrer_map(): array {
		$map = [];
		foreach ( self::referrer_patterns() as $platform => $domains ) {
			foreach ( $domains as $domain ) {
				$map[ $domain ] = $platform;
			}
		}
		return $map;
	}

	/**
	 * Build JS-compatible UTM source map for inline script.
	 *
	 * @return array<string, string>
	 */
	public static function js_utm_map(): array {
		$map = [];
		foreach ( self::utm_sources() as $platform => $sources ) {
			foreach ( $sources as $source ) {
				$map[ $source ] = $platform;
			}
		}
		return $map;
	}

	/**
	 * Classify a server-side user-agent string against bot patterns.
	 *
	 * @param string $user_agent The user agent string.
	 * @return string|null Platform slug or null if not a known AI bot.
	 */
	public static function classify_bot_ua( string $user_agent ): ?string {
		foreach ( self::bot_user_agents() as $platform => $patterns ) {
			foreach ( $patterns as $pattern ) {
				if ( false !== stripos( $user_agent, $pattern ) ) {
					return $platform;
				}
			}
		}
		return null;
	}
}
