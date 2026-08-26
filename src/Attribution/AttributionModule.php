<?php
/**
 * Attribution feature module — AI traffic tracking.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

class AttributionModule implements ModuleInterface {

	private Container $container;
	private TrackingEndpoint $tracking_endpoint;
	private CookieBridge $cookie_bridge;
	private OrderAttributor $order_attributor;
	private BotDetector $bot_detector;

	public function __construct( Container $container ) {
		$this->container         = $container;
		$this->tracking_endpoint = new TrackingEndpoint();
		$this->cookie_bridge     = new CookieBridge();
		$this->order_attributor  = new OrderAttributor();
		$this->bot_detector      = new BotDetector();
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		// REST endpoint for JS tracker.
		$this->tracking_endpoint->register();

		// Cookie → WC session bridge.
		$this->cookie_bridge->register();

		// Order attribution at checkout.
		$this->order_attributor->register();

		// Server-side bot detection.
		$this->bot_detector->register();

		// Inline JS tracker in footer.
		add_action( 'wp_footer', [ InlineTracker::class, 'render' ], 99 );
	}

	public function boot(): void {
		// Nothing to boot — all work is in register().
	}
}
