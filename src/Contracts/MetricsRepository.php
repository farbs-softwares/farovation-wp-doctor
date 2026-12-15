<?php
/**
 * Metrics data-access interface.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Contracts;

/**
 * Persistence contract for request performance metrics.
 */
interface MetricsRepository {

	/**
	 * Insert one sampled request metric row.
	 *
	 * @param array<string,mixed> $row Metric columns.
	 * @return void
	 */
	public function insert( array $row ): void;

	/**
	 * Aggregate expensive / slow routes.
	 *
	 * @param int $since_ts Unix timestamp.
	 * @return object[] agg rows: route, request_type, avg_duration_ms, max_duration_ms, query_count, sample_count.
	 */
	public function expensive_routes( int $since_ts ): array;

	/**
	 * Count requests in the window.
	 *
	 * @param int $since_ts Unix timestamp.
	 * @return int
	 */
	public function count( int $since_ts ): int;

	/**
	 * Rate of slow requests (>= threshold ms) in the window.
	 *
	 * @param int $since_ts Unix timestamp.
	 * @param int $threshold_ms Threshold.
	 * @return object{total:int,slow:int}
	 */
	public function slow_rate( int $since_ts, int $threshold_ms );

	/**
	 * Delete metrics older than the cutoff date.
	 *
	 * @param string $date Date string cutoff.
	 * @return int Rows removed.
	 */
	public function prune( string $date ): int;
}
