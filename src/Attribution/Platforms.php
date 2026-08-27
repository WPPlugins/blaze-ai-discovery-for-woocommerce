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
	 * Key = platform slug, value = array of UA substrings. Longer, more
	 * specific tokens are listed before their generic siblings.
	 *
	 * @return array<string, string[]>
	 */
	public static function bot_user_agents(): array {
		$bots = [
			'chatgpt'     => [ 'OAI-SearchBot', 'ChatGPT-User', 'GPTBot' ],
			'claude'      => [ 'Claude-SearchBot', 'Claude-User', 'ClaudeBot', 'Claude-Web', 'anthropic-ai' ],
			'perplexity'  => [ 'Perplexity-User', 'PerplexityBot' ],
			'google_ai'   => [ 'Google-Extended', 'GoogleOther' ],
			'copilot'     => [ 'bingbot' ],
			'meta'        => [ 'meta-externalagent', 'FacebookBot' ],
			'amazon'      => [ 'Amazonbot' ],
			'apple'       => [ 'Applebot-Extended' ],
			'commoncrawl' => [ 'CCBot' ],
			'bytedance'   => [ 'Bytespider' ],
		];

		/**
		 * Filter the AI bot user-agent map.
		 *
		 * @param array<string, string[]> $bots Platform slug => UA substrings.
		 */
		return apply_filters( 'blazeaid_bot_user_agents', $bots );
	}

	/**
	 * Crawler purpose per UA token: training corpora vs retrieval for live answers.
	 *
	 * @return array<string, string> UA substring => 'training'|'retrieval'.
	 */
	public static function bot_classes(): array {
		$classes = [
			'OAI-SearchBot'      => 'retrieval',
			'ChatGPT-User'       => 'retrieval',
			'GPTBot'             => 'training',
			'Claude-SearchBot'   => 'retrieval',
			'Claude-User'        => 'retrieval',
			'ClaudeBot'          => 'training',
			'Claude-Web'         => 'retrieval',
			'anthropic-ai'       => 'training',
			'Perplexity-User'    => 'retrieval',
			'PerplexityBot'      => 'retrieval',
			'Google-Extended'    => 'training',
			'GoogleOther'        => 'training',
			'bingbot'            => 'retrieval',
			'meta-externalagent' => 'training',
			'FacebookBot'        => 'training',
			'Amazonbot'          => 'training',
			'Applebot-Extended'  => 'training',
			'CCBot'              => 'training',
			'Bytespider'         => 'training',
		];

		/**
		 * Filter the crawler class map.
		 *
		 * @param array<string, string> $classes UA substring => 'training'|'retrieval'.
		 */
		return apply_filters( 'blazeaid_bot_classes', $classes );
	}

	/**
	 * Return the crawler class for a UA, or null if not a known AI bot.
	 *
	 * @param string $user_agent The user agent string.
	 * @return string|null 'training', 'retrieval', or null.
	 */
	public static function bot_class_for_ua( string $user_agent ): ?string {
		foreach ( self::bot_classes() as $token => $class ) {
			if ( false !== stripos( $user_agent, $token ) ) {
				return $class;
			}
		}
		return null;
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
