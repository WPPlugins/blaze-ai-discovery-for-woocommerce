<?php

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

class RobotsTxt implements CheckInterface {

	/** AI crawlers to check for blocks. */
	private const AI_BOTS = [
		'GPTBot'           => 'ChatGPT',
		'ChatGPT-User'     => 'ChatGPT',
		'Google-Extended'   => 'Google AI',
		'PerplexityBot'    => 'Perplexity',
		'ClaudeBot'        => 'Claude',
		'Applebot-Extended' => 'Apple AI',
	];

	public function name(): string {
		return __( 'Robots.txt — AI Crawlers', 'blaze-ai-discovery-for-woocommerce' );
	}

	public function run(): array {
		$robots_url = home_url( '/robots.txt' );
		$response   = wp_remote_get( $robots_url, [
			'timeout'   => 10,
			'sslverify' => false,
		] );

		if ( is_wp_error( $response ) ) {
			return [
				'status'  => 'warning',
				'message' => __( 'Could not read robots.txt. Ensure it is accessible.', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		$body    = wp_remote_retrieve_body( $response );
		$blocked = [];

		foreach ( self::AI_BOTS as $bot => $platform ) {
			// Check for User-agent: BotName followed by Disallow: /
			if ( preg_match( '/User-agent:\s*' . preg_quote( $bot, '/' ) . '\s*\n\s*Disallow:\s*\//mi', $body ) ) {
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
}
