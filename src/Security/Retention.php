<?php
/**
 * Retention policy executor.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Security;

use Farovation\WpDoctor\Contracts\EventRepository;
use Farovation\WpDoctor\Contracts\JobRepository;
use Farovation\WpDoctor\Contracts\MetricsRepository;
use Farovation\WpDoctor\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Applies the configured retention windows (metrics 24h, events 90d, jobs 30d)
 * and log rotation. Called by cron and by `wp fwd cleanup`.
 */
final class Retention {

	/**
	 * Metrics repo.
	 *
	 * @var MetricsRepository
	 */
	private $metrics;

	/**
	 * Events repo.
	 *
	 * @var EventRepository
	 */
	private $events;

	/**
	 * Jobs repo.
	 *
	 * @var JobRepository
	 */
	private $jobs;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param MetricsRepository $metrics  Metrics.
	 * @param EventRepository   $events   Events.
	 * @param JobRepository     $jobs     Jobs.
	 * @param Settings          $settings Settings.
	 */
	public function __construct(
		MetricsRepository $metrics,
		EventRepository $events,
		JobRepository $jobs,
		Settings $settings
	) {
		$this->metrics  = $metrics;
		$this->events   = $events;
		$this->jobs     = $jobs;
		$this->settings = $settings;
	}

	/**
	 * Run all retention rules. Returns a summary array of removed counts.
	 *
	 * @return array<string,int>
	 */
	public function cleanup(): array {
		$now = current_time( 'mysql', true );

		$metrics_days = max( 1, (int) $this->settings->get( 'metrics_retention_days', 1 ) );
		$events_days  = max( 7, (int) $this->settings->get( 'events_retention_days', 90 ) );
		$jobs_days    = 30;

		$removed = array(
			'metrics' => $this->metrics->prune( gmdate( 'Y-m-d H:i:s', time() - $metrics_days * DAY_IN_SECONDS ) ),
			'events'  => $this->events->prune( gmdate( 'Y-m-d H:i:s', time() - $events_days * DAY_IN_SECONDS ) ),
			'jobs'    => $this->jobs->prune( gmdate( 'Y-m-d H:i:s', time() - $jobs_days * DAY_IN_SECONDS ) ),
			'logs'    => 0,
		);

		// Rotate old change backups carefully: keep 30 recent backups.
		$removed['backups'] = $this->prune_backups( 30 );

		return $removed;
	}

	/**
	 * Remove old backup files, keeping the most recent count.
	 *
	 * @param int $keep Number of files to keep.
	 * @return int Removed file count.
	 */
	private function prune_backups( int $keep ): int {
		$dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'fwd/backups';
		if ( ! is_dir( $dir ) ) {
			return 0;
		}

		$files = glob( $dir . '/*' ) ?: array();
		if ( count( $files ) <= $keep ) {
			return 0;
		}

		// Oldest first.
		usort(
			$files,
			static function ( $a, $b ) {
				return (int) @filemtime( $a ) <=> (int) @filemtime( $b );
			}
		);

		$to_remove = array_slice( $files, 0, count( $files ) - $keep );
		$removed   = 0;
		foreach ( $to_remove as $file ) {
			if ( is_file( $file ) && false !== strpos( basename( $file ), '.bak' ) ) {
				@unlink( $file );
				$removed++;
			}
		}
		unset( $now );
		return $removed;
	}
}
