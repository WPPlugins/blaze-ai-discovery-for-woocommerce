<?php
/**
 * "Robots.txt — AI Crawlers" audit row: does robots.txt disallow any of the
 * headline AI crawlers? Uses the same parser, paths and evaluation as the
 * "AI Crawler Access" row (CrawlerAccess\RobotsParser / RobotsRules /
 * CrawlerAccessCheck::robots_result) so the two rows cannot disagree.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Audit\CrawlerAccess\CrawlerAccessCheck;
use BlazeAiDiscovery\Audit\CrawlerAccess\RobotsParser;
use BlazeAiDiscovery\Audit\CrawlerAccess\RobotsRules;
use BlazeAiDiscovery\Audit\CrawlerAccess\SelfFetch;

class RobotsTxt implements CheckInterface {

	/** AI crawlers to check for blocks. */
	private const AI_BOTS = [
		'GPTBot'            => 'ChatGPT',
		'ChatGPT-User'      => 'ChatGPT',
		'Google-Extended'   => 'Google AI',
		'PerplexityBot'     => 'Perplexity',
		'ClaudeBot'         => 'Claude',
		'Applebot-Extended' => 'Apple AI',
	];

	public function name(): string {
		return __( 'Robots.txt — AI Crawlers', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		$response = wp_remote_get( SelfFetch::robots_url(), [
			'timeout'    => 10,
			'user-agent' => SelfFetch::user_agent(),
		] );

		if ( is_wp_error( $response ) ) {
			return [
				'status'  => 'warning',
				'message' => __( 'Could not read robots.txt. Ensure it is accessible.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		// 401/403/407/429/5xx or a bot challenge: the rules could not be read,
		// which is not the same as "no rules".
		$unverifiable = SelfFetch::unverifiable( $response );
		if ( null !== $unverifiable ) {
			return [
				'status'  => 'warning',
				'message' => SelfFetch::unverifiable_message( $unverifiable ),
			];
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		// A missing robots.txt (404) disallows nobody.
		$body  = ( $code >= 200 && $code < 300 ) ? (string) wp_remote_retrieve_body( $response ) : '';
		$rules = RobotsParser::parse( $body );
		$paths = CrawlerAccessCheck::robots_paths( CrawlerAccessCheck::product_url() );

		$blocked = [];
		foreach ( self::AI_BOTS as $bot => $platform ) {
			if ( self::disallowed( CrawlerAccessCheck::robots_result( $rules, $bot, $paths ) ) ) {
				$blocked[] = "{$platform} ({$bot})";
			}
		}

		if ( ! empty( $blocked ) ) {
			return [
				'status'  => 'warning',
				'message' => sprintf(
					/* translators: %s: comma-separated list of blocked bots */
					__( 'Your robots.txt is blocking these AI crawlers: %s. Remove these rules to allow AI discovery. (We recommend but will not auto-modify your robots.txt.)', 'blaze-ai-discovery-for-woocommerce' ),
					implode( ', ', $blocked )
				),
			];
		}

		return [
			'status'  => 'pass',
			'message' => __( 'Robots.txt does not block any known AI crawlers.', 'blaze-ai-discovery-for-woocommerce' ),
		];
	}

	private static function disallowed( string $result ): bool {
		return in_array( $result, [ RobotsRules::DISALLOWED_NAMED, RobotsRules::DISALLOWED_WILDCARD ], true );
	}
}
