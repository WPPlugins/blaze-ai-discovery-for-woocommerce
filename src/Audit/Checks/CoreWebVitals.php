<?php
/**
 * Core Web Vitals audit row: mobile field data (LCP, INP, CLS, TTFB) for the
 * store's origin from Google's Chrome UX Report, fetched through
 * api.blazecommerce.io/v1/cwv (docs/api/cwv.md). Replaces the 1.0.x
 * PageSpeed check.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\Checks;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Cloud\CloudClient;
use BlazeAiDiscovery\Cloud\Consent;
use BlazeAiDiscovery\Cloud\PayloadCache;
use BlazeAiDiscovery\Cloud\PayloadSanitizer;

class CoreWebVitals implements CheckInterface {

	public const CACHE_KEY = 'blazeaid_cwv';

	public const ENDPOINT = 'cwv';

	public const LINK_URL = 'https://web.dev/articles/vitals';

	private const MIN_TTL = HOUR_IN_SECONDS;

	private const MAX_TTL = DAY_IN_SECONDS;

	/** Metric ids in display order. */
	private const METRICS = [ 'lcp', 'inp', 'cls', 'ttfb' ];

	/** The metrics that decide `overall` (TTFB is informational). */
	private const CORE_METRICS = [ 'lcp', 'inp', 'cls' ];

	/** Google's p75 thresholds per metric: [ good up to, poor above ]. */
	private const THRESHOLDS = [
		'lcp'  => [ 2500, 4000 ],
		'inp'  => [ 200, 500 ],
		'cls'  => [ 0.1, 0.25 ],
		'ttfb' => [ 800, 1800 ],
	];

	private const RATINGS = [ 'good', 'needs_improvement', 'poor' ];

	/** Top-level keys the /v1/cwv payload must carry (on top of `version`). */
	private const REQUIRED_KEYS = [ 'has_data' ];

	private const STATUS_BY_RATING = [
		'good'              => 'pass',
		'needs_improvement' => 'warning',
		'poor'              => 'fail',
	];

	public function name(): string {
		return __( 'Core Web Vitals (mobile, real users)', 'blaze-ai-discovery-for-woocommerce' );
	}

	/**
	 * Never throws: any Throwable becomes a warning row with notice
	 * `internal_error`, so one broken cloud call cannot take the audit down.
	 *
	 * @return array{status: string, message: string, link?: array, notice?: string, notices: array, cwv?: array}
	 */
	public function run(): array {
		try {
			return $this->evaluate();
		} catch ( \Throwable $e ) {
			return self::notice_result( 'internal_error' );
		}
	}

	private function evaluate(): array {
		if ( ! Consent::granted() ) {
			return self::notice_result( 'consent_off' );
		}

		$payload = PayloadCache::get( self::CACHE_KEY );

		if ( null === $payload ) {
			$response = CloudClient::post( self::ENDPOINT, [], self::REQUIRED_KEYS );

			if ( is_wp_error( $response ) ) {
				$data    = $response->get_error_data();
				$notices = ( is_array( $data ) && isset( $data['notices'] ) ) ? $data['notices'] : [];

				return self::notice_result( self::notice_code( (string) $response->get_error_code() ), $notices );
			}

			if ( ! is_array( $response ) ) {
				return self::notice_result( 'http_error' );
			}

			$payload = self::normalise( $response );
			PayloadCache::set( self::CACHE_KEY, $payload, $payload['ttl'] );
		}

		return self::data_result( $payload );
	}

	/**
	 * Reduce the service response to the fields the row renders, with every
	 * value typed and every string sanitised (the payload is cached and later
	 * returned through REST). Ratings and `overall` come from the service and
	 * are recomputed from Google's thresholds when missing or unknown.
	 *
	 * @param array $response Decoded /v1/cwv body.
	 * @return array{ttl: int, generated_at: string, has_data: bool, overall: string, period: ?array, metrics: array, notices: array}
	 */
	public static function normalise( array $response ): array {
		$metrics = [];
		$raw     = ( isset( $response['metrics'] ) && is_array( $response['metrics'] ) ) ? $response['metrics'] : [];

		foreach ( self::METRICS as $id ) {
			$metric = $raw[ $id ] ?? null;
			if ( ! is_array( $metric ) || ! isset( $metric['p75'] ) || ! is_numeric( $metric['p75'] ) ) {
				continue;
			}

			$p75    = (float) $metric['p75'];
			$unit   = ( isset( $metric['unit'] ) && in_array( $metric['unit'], [ 'ms', 'score' ], true ) ) ? $metric['unit'] : ( 'cls' === $id ? 'score' : 'ms' );
			$rating = ( isset( $metric['rating'] ) && is_string( $metric['rating'] ) ) ? strtolower( $metric['rating'] ) : '';
			if ( ! in_array( $rating, self::RATINGS, true ) ) {
				$rating = self::rate( $id, $p75 );
			}

			$metrics[ $id ] = [
				'label'      => strtoupper( $id ),
				'p75'        => $p75,
				'unit'       => $unit,
				'rating'     => $rating,
				'good_share' => ( isset( $metric['good_share'] ) && is_numeric( $metric['good_share'] ) ) ? (float) $metric['good_share'] : null,
				'display'    => self::format( $p75, $unit ),
			];
		}

		$has_data = ! empty( $response['has_data'] ) && ! empty( array_intersect_key( $metrics, array_flip( self::CORE_METRICS ) ) );

		$overall = ( isset( $response['overall'] ) && is_string( $response['overall'] ) ) ? strtolower( $response['overall'] ) : '';
		if ( ! in_array( $overall, self::RATINGS, true ) ) {
			$overall = self::overall( $metrics );
		}
		if ( ! $has_data ) {
			$overall = 'no_data';
		}

		$period = null;
		if ( isset( $response['period'] ) && is_array( $response['period'] ) ) {
			$period = [
				'first' => self::text( $response['period']['first'] ?? '' ),
				'last'  => self::text( $response['period']['last'] ?? '' ),
			];
		}

		return [
			'ttl'          => self::clamp_ttl( $response['ttl'] ?? null ),
			'generated_at' => self::text( $response['generated_at'] ?? '' ),
			'has_data'     => $has_data,
			'overall'      => $overall,
			'period'       => $period,
			'metrics'      => $metrics,
			'notices'      => PayloadSanitizer::notices( $response['notices'] ?? [] ),
		];
	}

	/**
	 * Cache lifetime from the service's `ttl`: clamped to [1 h, 24 h];
	 * anything unusable (missing, non-numeric, zero, negative) means 24 h.
	 *
	 * @param mixed $ttl Raw `ttl` value from the response.
	 */
	public static function clamp_ttl( $ttl ): int {
		if ( ! is_numeric( $ttl ) || (float) $ttl <= 0 ) {
			return self::MAX_TTL;
		}

		return max( self::MIN_TTL, min( self::MAX_TTL, (int) $ttl ) );
	}

	/**
	 * @param array $payload Normalised payload (see normalise()).
	 */
	private static function data_result( array $payload ): array {
		$cwv = [
			'overall' => $payload['overall'],
			'period'  => $payload['period'],
			'metrics' => $payload['metrics'],
		];

		if ( ! $payload['has_data'] ) {
			$result        = self::notice_result( 'no_data', $payload['notices'] );
			$result['cwv'] = $cwv;
			$result['link'] = self::link();

			return $result;
		}

		return [
			'status'  => self::STATUS_BY_RATING[ $payload['overall'] ] ?? 'warning',
			'message' => self::message( $payload['metrics'] ),
			'link'    => self::link(),
			'notices' => $payload['notices'],
			'cwv'     => $cwv,
		];
	}

	/**
	 * "LCP 3.3 s (needs improvement), INP 138 ms (good), CLS 0.00 (good) — TTFB 3.3 s (poor)."
	 *
	 * @param array<string, array{label: string, display: string, rating: string}> $metrics Normalised metrics, at least one core metric.
	 */
	private static function message( array $metrics ): string {
		$parts = [];
		foreach ( self::CORE_METRICS as $id ) {
			if ( isset( $metrics[ $id ] ) ) {
				$parts[] = self::metric_phrase( $metrics[ $id ] );
			}
		}

		$message = implode( ', ', $parts );

		if ( isset( $metrics['ttfb'] ) ) {
			$message .= ' — ' . self::metric_phrase( $metrics['ttfb'] );
		}

		return $message . '.';
	}

	/**
	 * @param array{label: string, display: string, rating: string} $metric Normalised metric.
	 */
	private static function metric_phrase( array $metric ): string {
		return sprintf(
			/* translators: 1: metric name (LCP, INP, CLS, TTFB), 2: value with unit, 3: rating (good, needs improvement, poor) */
			__( '%1$s %2$s (%3$s)', 'blaze-ai-discovery-for-woocommerce' ),
			$metric['label'],
			$metric['display'],
			self::rating_label( $metric['rating'] )
		);
	}

	private static function rating_label( string $rating ): string {
		switch ( $rating ) {
			case 'good':
				return __( 'good', 'blaze-ai-discovery-for-woocommerce' );
			case 'poor':
				return __( 'poor', 'blaze-ai-discovery-for-woocommerce' );
			default:
				return __( 'needs improvement', 'blaze-ai-discovery-for-woocommerce' );
		}
	}

	/**
	 * Milliseconds read as seconds from one second up ("3.3 s"), otherwise
	 * whole milliseconds ("138 ms"); CLS is a unitless score ("0.05").
	 */
	private static function format( float $p75, string $unit ): string {
		if ( 'score' === $unit ) {
			return number_format_i18n( $p75, 2 );
		}

		if ( $p75 >= 1000 ) {
			return sprintf(
				/* translators: %s: number of seconds, e.g. 3.3 */
				__( '%s s', 'blaze-ai-discovery-for-woocommerce' ),
				number_format_i18n( $p75 / 1000, 1 )
			);
		}

		return sprintf(
			/* translators: %s: number of milliseconds, e.g. 138 */
			__( '%s ms', 'blaze-ai-discovery-for-woocommerce' ),
			number_format_i18n( $p75, 0 )
		);
	}

	/**
	 * Google's rating for a p75 value.
	 */
	public static function rate( string $metric, float $p75 ): string {
		$thresholds = self::THRESHOLDS[ $metric ] ?? null;
		if ( null === $thresholds ) {
			return 'needs_improvement';
		}
		if ( $p75 <= $thresholds[0] ) {
			return 'good';
		}

		return $p75 > $thresholds[1] ? 'poor' : 'needs_improvement';
	}

	/**
	 * Worst rating among the core metrics present; `no_data` when none are.
	 *
	 * @param array<string, array{rating: string}> $metrics Normalised metrics.
	 */
	public static function overall( array $metrics ): string {
		$worst = null;
		foreach ( self::CORE_METRICS as $id ) {
			if ( ! isset( $metrics[ $id ] ) ) {
				continue;
			}
			$rank = (int) array_search( $metrics[ $id ]['rating'], self::RATINGS, true );
			if ( null === $worst || $rank > $worst ) {
				$worst = $rank;
			}
		}

		return null === $worst ? 'no_data' : self::RATINGS[ $worst ];
	}

	/**
	 * Map a CloudClient / transport WP_Error code onto the row's notice codes.
	 */
	private static function notice_code( string $code ): string {
		switch ( $code ) {
			case 'consent_required':
				return 'consent_off';
			case 'site_verification_failed':
			case 'rate_limited':
			case 'disabled':
				return $code;
			case CloudClient::ERROR_BUDGET_EXHAUSTED:
				return 'pending';
			case CloudClient::ERROR_BAD_PAYLOAD:
				return 'bad_payload';
			default:
				return 'http_error';
		}
	}

	/**
	 * A warning row carrying a notice code. The service's own notices (if
	 * any) are sanitised and surfaced: for `no_data` the service text is the
	 * message; for errors it follows the local explanation.
	 *
	 * A `pending` row (the inline audit's cloud budget ran out) carries
	 * status `pending`: the queued background audit replaces it.
	 *
	 * @param string $code    consent_off | no_data | site_verification_failed | rate_limited | disabled | bad_payload | pending | http_error | internal_error.
	 * @param array  $notices Raw server notices.
	 */
	private static function notice_result( string $code, array $notices = [] ): array {
		$notices = PayloadSanitizer::notices( $notices );
		$message = self::notice_text( $code );
		$server  = ( isset( $notices[0]['text'] ) && '' !== $notices[0]['text'] ) ? $notices[0]['text'] : '';

		if ( '' !== $server ) {
			$message = 'no_data' === $code ? $server : $message . ' ' . $server;
		}

		$result = [
			'status'  => 'pending' === $code ? 'pending' : 'warning',
			'message' => $message,
			'notice'  => $code,
			'notices' => $notices,
		];

		if ( 'consent_off' === $code ) {
			$result['link'] = [
				'url'   => admin_url( 'admin.php?page=blazeaid-audit' ),
				'label' => __( 'Enable cloud checks', 'blaze-ai-discovery-for-woocommerce' ),
			];
		}

		return $result;
	}

	private static function notice_text( string $code ): string {
		switch ( $code ) {
			case 'consent_off':
				return __( 'Cloud checks are off. Enable them to see mobile Core Web Vitals from real Chrome users (sends your store URL to Blaze Commerce).', 'blaze-ai-discovery-for-woocommerce' );
			case 'no_data':
				return __( 'Google does not have enough real-user data for this store yet. Core Web Vitals appear once the store gets steady Chrome traffic.', 'blaze-ai-discovery-for-woocommerce' );
			case 'site_verification_failed':
				return __( 'Blaze Commerce could not verify this site, so Core Web Vitals were not fetched. Make sure the store is publicly reachable and re-run the audit.', 'blaze-ai-discovery-for-woocommerce' );
			case 'rate_limited':
				return __( 'Rate limit reached for Core Web Vitals lookups. Please try again tomorrow.', 'blaze-ai-discovery-for-woocommerce' );
			case 'disabled':
				return __( 'The Core Web Vitals service is temporarily unavailable. Re-run the audit later.', 'blaze-ai-discovery-for-woocommerce' );
			case 'pending':
				return __( 'Cloud check still running — Core Web Vitals will appear here when the background audit finishes.', 'blaze-ai-discovery-for-woocommerce' );
			case 'bad_payload':
				return __( 'The Core Web Vitals service answered with something other than a result (a network or firewall page, most likely). Re-run the audit later.', 'blaze-ai-discovery-for-woocommerce' );
			case 'internal_error':
				return __( 'The Core Web Vitals check hit an unexpected error. Re-run the audit; if it keeps happening, contact Blaze Commerce support.', 'blaze-ai-discovery-for-woocommerce' );
			default:
				return __( 'Core Web Vitals could not be fetched right now. Please try again later.', 'blaze-ai-discovery-for-woocommerce' );
		}
	}

	private static function link(): array {
		return [
			'url'   => self::LINK_URL,
			'label' => __( 'What these mean', 'blaze-ai-discovery-for-woocommerce' ),
		];
	}

	/**
	 * @param mixed $value Raw string field.
	 */
	private static function text( $value ): string {
		return is_string( $value ) ? html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
	}
}
