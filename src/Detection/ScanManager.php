<?php
/**
 * Coordinates scan runs: builds the context, runs scanners, persists
 * findings into events and returns a summary.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

use Farovation\WpDoctor\Contracts\ChangeRepository;
use Farovation\WpDoctor\Contracts\EventRepository;
use Farovation\WpDoctor\Contracts\JobRepository;
use Farovation\WpDoctor\Contracts\MetricsRepository;
use Farovation\WpDoctor\Logging\Logger;
use Farovation\WpDoctor\Support\Fingerprint;
use Farovation\WpDoctor\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the configured scan categories and upserts findings into events.
 */
final class ScanManager {

	/**
	 * Registered scanners, keyed by scan category.
	 *
	 * @var Scanner[]
	 */
	private $scanners = array();

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Events repo.
	 *
	 * @var EventRepository
	 */
	private $events;

	/**
	 * Metrics repo.
	 *
	 * @var MetricsRepository
	 */
	private $metrics;

	/**
	 * Changes repo.
	 *
	 * @var ChangeRepository
	 */
	private $changes;

	/**
	 * Jobs repo.
	 *
	 * @var JobRepository
	 */
	private $jobs;

	/**
	 * Constructor.
	 *
	 * @param Settings          $settings Settings.
	 * @param EventRepository   $events   Events.
	 * @param MetricsRepository $metrics  Metrics.
	 * @param ChangeRepository  $changes  Changes.
	 * @param JobRepository     $jobs     Jobs.
	 */
	public function __construct(
		Settings $settings,
		EventRepository $events,
		MetricsRepository $metrics,
		ChangeRepository $changes,
		JobRepository $jobs
	) {
		$this->settings = $settings;
		$this->events   = $events;
		$this->metrics  = $metrics;
		$this->changes  = $changes;
		$this->jobs     = $jobs;
	}

	/**
	 * Register a scanner.
	 *
	 * @param Scanner $scanner Scanner.
	 * @return void
	 */
	public function register( Scanner $scanner ): void {
		$this->scanners[ $scanner->key() ] = $scanner;
	}

	/**
	 * All scanner keys.
	 *
	 * @return string[]
	 */
	public function keys(): array {
		return array_keys( $this->scanners );
	}

	/**
	 * Run one or more scan categories and persist findings.
	 *
	 * @param string|string[] $categories Category or list. Empty = all.
	 * @param bool            $from_cli   Heavy scan (CLI).
	 * @param bool            $dry_run    Do not persist.
	 * @return array{scanned:string[],persisted:int,total:int,events:array<int,array<string,mixed>>}
	 */
	public function run( $categories = array(), bool $from_cli = false, bool $dry_run = false ): array {
		$selected = $this->selected_keys( $categories );
		$context  = new ScanContext(
			$this->settings,
			$this->events,
			$this->metrics,
			$this->changes,
			$this->jobs,
			$from_cli
		);

		Logger::debug( 'Scan started', array( 'categories' => $selected, 'dry_run' => $dry_run ) );

		$result = array(
			'scanned'  => array(),
			'persisted' => 0,
			'total'    => 0,
			'events'   => array(),
		);

		if ( $dry_run ) {
			$context = new class( $context ) extends ScanContext {
				/**
				 * Prevent writes during dry-run by wrapping events repo with a no-op.
				 *
				 * @var \Farovation\WpDoctor\Contracts\EventRepository|null
				 */
				private $real;

				/**
				 * Constructor.
				 *
				 * @param ScanContext $inner Inner context.
				 */
				public function __construct( $inner ) {
					parent::__construct(
						$inner->settings(),
						$inner->events(),
						$inner->metrics(),
						$inner->changes(),
						$inner->jobs(),
						$inner->from_cli()
					);
					$this->real = $inner->events();
				}

				/**
				 * No-op events repository in dry-run mode.
				 *
				 * @return EventRepository
				 */
				public function events(): EventRepository {
					return new class() implements EventRepository {
						/**
						 * {@inheritDoc}
						 */
						public function upsert( $type, $severity, $fingerprint, $title, $summary, $evidence, $recommendation ) {
							return 0;
						}

						/**
						 * {@inheritDoc}
						 */
						public function find_by_fingerprint( $fingerprint ) {
							return null;
						}

						/**
						 * {@inheritDoc}
						 */
						public function find( $id ) {
							return null;
						}

						/**
						 * {@inheritDoc}
						 */
						public function query( $filters = array() ) {
							return array();
						}

						/**
						 * {@inheritDoc}
						 */
						public function count_open( $severity = null ) {
							return 0;
						}

						/**
						 * {@inheritDoc}
						 */
						public function resolve( $id, $reason = '' ) {
							return true;
						}

						/**
						 * {@inheritDoc}
						 */
						public function prune( $date ) {
							return 0;
						}
					};
				}
			};
		}

		foreach ( $selected as $key ) {
			if ( empty( $this->scanners[ $key ] ) ) {
				continue;
			}

			$scanner = $this->scanners[ $key ];
			$result['scanned'][] = $key;

			try {
				$findings = $scanner->run( $context );
			} catch ( \Throwable $e ) {
				Logger::error( 'Scanner ' . $key . ' failed', array( 'error' => $e->getMessage() ) );
				$result['events'][] = array(
					'type'      => 'system/scanner_error',
					'severity'  => 'high',
					'title'     => sprintf( 'Scanner %s failed', $key ),
					'summary'   => $e->getMessage(),
					'evidence'  => array( 'scanner' => $key ),
					'dry_run'   => $dry_run,
				);
				$result['total']++;
				continue;
			}

			foreach ( $findings as $finding ) {
				if ( ! $finding instanceof ScanFinding ) {
					continue;
				}
				$result['total']++;

				$fingerprint = Fingerprint::make( $finding->type(), $finding->fingerprint_parts() );

				$result['events'][] = array(
					'type'           => $finding->type(),
					'severity'       => $finding->severity(),
					'fingerprint'    => $fingerprint,
					'title'          => $finding->title(),
					'summary'        => $finding->summary(),
					'evidence'       => $finding->evidence(),
					'recommendation' => $finding->recommendation(),
					'dry_run'        => $dry_run,
				);

				if ( ! $dry_run ) {
					$this->events->upsert(
						$finding->type(),
						$finding->severity(),
						$fingerprint,
						$finding->title(),
						$finding->summary(),
						$finding->evidence(),
						$finding->recommendation()
					);
					$result['persisted']++;
				}
			}
		}

		return $result;
	}

	/**
	 * Normalize the category selection.
	 *
	 * @param string|string[] $categories Categories.
	 * @return string[]
	 */
	private function selected_keys( $categories ): array {
		if ( is_string( $categories ) && '' !== $categories ) {
			$categories = array( $categories );
		}
		if ( ! is_array( $categories ) || empty( $categories ) ) {
			return $this->keys();
		}
		$clean = array();
		foreach ( $categories as $key ) {
			$key = sanitize_key( $key );
			if ( array_key_exists( $key, $this->scanners ) ) {
				$clean[] = $key;
			}
		}
		return $clean;
	}
}
