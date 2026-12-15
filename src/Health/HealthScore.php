<?php
/**
 * Health score calculator.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Health;

use Farovation\WpDoctor\Contracts\EventRepository;
use Farovation\WpDoctor\Support\Severity;

defined( 'ABSPATH' ) || exit;

/**
 * Computes a 0–100 health score from open events by severity and recency.
 * Score 100 = perfectly healthy. Best-effort additive model.
 */
final class HealthScore {

	/**
	 * Event repository.
	 *
	 * @var EventRepository
	 */
	private $events;

	/**
	 * Constructor.
	 *
	 * @param EventRepository $events Events.
	 */
	public function __construct( EventRepository $events ) {
		$this->events = $events;
	}

	/**
	 * Compute the current score.
	 *
	 * @return int
	 */
	public function score(): int {
		$open = $this->events->query( array(
			'status' => 'open',
			'limit'  => 200,
		) );

		if ( empty( $open ) ) {
			return 100;
		}

		$score = 100;
		$now   = time();

		foreach ( $open as $event ) {
			$severity = (string) ( $event->severity ?? 'medium' );
			$age_days = max( 0, ( $now - strtotime( (string) ( $event->last_seen_at ?? current_time( 'mysql' ) ) ) ) / DAY_IN_SECONDS );

			$weights = array(
				Severity::CRITICAL => 18,
				Severity::HIGH     => 12,
				Severity::MEDIUM   => 7,
				Severity::LOW      => 3,
				Severity::INFO     => 1,
			);
			$weight = $weights[ $severity ] ?? 3;

			// Older issues count slightly less.
			$recency = max( 0.4, 1 - $age_days / 60 );

			$score -= ( $weight * $recency );
		}

		return max( 0, min( 100, (int) round( $score ) ) );
	}

	/**
	 * Score breakdown by severity.
	 *
	 * @return array<string,int>
	 */
	public function breakdown(): array {
		return array(
			'critical' => $this->events->count_open( Severity::CRITICAL ),
			'high'     => $this->events->count_open( Severity::HIGH ),
			'medium'   => $this->events->count_open( Severity::MEDIUM ),
			'low'      => $this->events->count_open( Severity::LOW ),
			'info'     => $this->events->count_open( Severity::INFO ),
		);
	}
}
