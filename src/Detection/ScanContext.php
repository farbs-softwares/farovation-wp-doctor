<?php
/**
 * Scan context passed to every scanner.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

use Farovation\WpDoctor\Contracts\ChangeRepository;
use Farovation\WpDoctor\Contracts\EventRepository;
use Farovation\WpDoctor\Contracts\JobRepository;
use Farovation\WpDoctor\Contracts\MetricsRepository;
use Farovation\WpDoctor\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Value object bundling the services scanners need. Constructed by the
 * ScanManager before running a scan batch.
 */
final class ScanContext {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Events repository.
	 *
	 * @var EventRepository
	 */
	private $events;

	/**
	 * Metrics repository.
	 *
	 * @var MetricsRepository
	 */
	private $metrics;

	/**
	 * Changes repository.
	 *
	 * @var ChangeRepository
	 */
	private $changes;

	/**
	 * Jobs repository.
	 *
	 * @var JobRepository
	 */
	private $jobs;

	/**
	 * True when invoked from CLI (allows heavier full scans).
	 *
	 * @var bool
	 */
	private $from_cli;

	/**
	 * Unix timestamp the scan started.
	 *
	 * @var int
	 */
	private $started_at;

	/**
	 * Constructor.
	 *
	 * @param Settings          $settings Settings.
	 * @param EventRepository   $events   Events.
	 * @param MetricsRepository $metrics  Metrics.
	 * @param ChangeRepository  $changes  Changes.
	 * @param JobRepository     $jobs     Jobs.
	 * @param bool              $from_cli Running from WP-CLI.
	 */
	public function __construct(
		Settings $settings,
		EventRepository $events,
		MetricsRepository $metrics,
		ChangeRepository $changes,
		JobRepository $jobs,
		bool $from_cli = false
	) {
		$this->settings   = $settings;
		$this->events     = $events;
		$this->metrics    = $metrics;
		$this->changes    = $changes;
		$this->jobs       = $jobs;
		$this->from_cli   = $from_cli;
		$this->started_at = time();
	}

	/**
	 * Settings.
	 *
	 * @return Settings
	 */
	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * Events.
	 *
	 * @return EventRepository
	 */
	public function events(): EventRepository {
		return $this->events;
	}

	/**
	 * Metrics.
	 *
	 * @return MetricsRepository
	 */
	public function metrics(): MetricsRepository {
		return $this->metrics;
	}

	/**
	 * Changes.
	 *
	 * @return ChangeRepository
	 */
	public function changes(): ChangeRepository {
		return $this->changes;
	}

	/**
	 * Jobs.
	 *
	 * @return JobRepository
	 */
	public function jobs(): JobRepository {
		return $this->jobs;
	}

	/**
	 * From CLI?
	 *
	 * @return bool
	 */
	public function from_cli(): bool {
		return $this->from_cli;
	}

	/**
	 * Started unix timestamp.
	 *
	 * @return int
	 */
	public function started_at(): int {
		return $this->started_at;
	}
}
