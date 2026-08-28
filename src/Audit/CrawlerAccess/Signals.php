<?php
/**
 * Immutable per-crawler signal bundle consumed by Verdict::for().
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Audit\CrawlerAccess;

defined( 'ABSPATH' ) || exit;

/**
 * Collects everything Verdict::for() needs to judge one crawler: the
 * robots.txt rule result, the origin bot-log last-seen date, the outside-in
 * probe results (this crawler's UA and the control UA), and the plugin's
 * own self-fetch edge fingerprint.
 */
class Signals {

	public const ROBOTS_OK      = 'ok';
	public const ROBOTS_MISSING = 'missing';
	public const ROBOTS_ERROR   = 'error';

	private string $robots;

	private ?string $last_seen;

	/**
	 * @var array<int, array{egress: string, status: ?int, fingerprint: ?string, vendor: ?string, error: ?string}>|null
	 */
	private ?array $probe;

	/**
	 * @var array<int, array{egress: string, status: ?int, fingerprint: ?string, vendor: ?string, error: ?string}>|null
	 */
	private ?array $control;

	private bool $cf_present;

	private ?string $host;

	private string $robots_status;

	/**
	 * @param string      $robots        RobotsRules::evaluate() result for this crawler.
	 * @param string|null $last_seen     Most recent origin bot-log hit (MySQL datetime), or null if not seen.
	 * @param array|null  $probe         Per-egress probe results for this crawler's UA, or null if no probe ran.
	 * @param array|null  $control       Per-egress probe results for the control (desktop Chrome) UA.
	 * @param bool        $cf_present    Whether the plugin's own self-fetch saw a cf-ray header.
	 * @param string|null $host          Edge/hosting layer detected by the self-fetch (cloudflare|sucuri|kinsta|null).
	 * @param string      $robots_status How the self-fetch of robots.txt went: ok (2xx), missing (404/410) or error (transport error / other status).
	 */
	public function __construct(
		string $robots,
		?string $last_seen,
		?array $probe,
		?array $control,
		bool $cf_present,
		?string $host,
		string $robots_status = self::ROBOTS_OK
	) {
		$this->robots        = $robots;
		$this->last_seen     = $last_seen;
		$this->probe         = $probe;
		$this->control       = $control;
		$this->cf_present    = $cf_present;
		$this->host          = $host;
		$this->robots_status = $robots_status;
	}

	public function robots(): string {
		return $this->robots;
	}

	public function robots_status(): string {
		return $this->robots_status;
	}

	public function last_seen(): ?string {
		return $this->last_seen;
	}

	/**
	 * @return array<int, array{egress: string, status: ?int, fingerprint: ?string, vendor: ?string, error: ?string}>|null
	 */
	public function probe(): ?array {
		return $this->probe;
	}

	/**
	 * @return array<int, array{egress: string, status: ?int, fingerprint: ?string, vendor: ?string, error: ?string}>|null
	 */
	public function control(): ?array {
		return $this->control;
	}

	public function cf_present(): bool {
		return $this->cf_present;
	}

	public function host(): ?string {
		return $this->host;
	}
}
