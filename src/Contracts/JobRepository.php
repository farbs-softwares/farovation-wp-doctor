<?php
/**
 * Background job data-access interface.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Contracts;

/**
 * Persistence contract for the internal job queue.
 */
interface JobRepository {

	/**
	 * Queue a job.
	 *
	 * @param string       $type    Job type, e.g. scan|email_report|cleanup.
	 * @param array<mixed> $payload Job payload.
	 * @param int          $delay   Seconds to delay availability.
	 * @return int Job id.
	 */
	public function push( string $type, array $payload, int $delay = 0 ): int;

	/**
	 * Claim the next available, unlocked job atomically.
	 *
	 * @return object|null Claimed job row.
	 */
	public function claim();

	/**
	 * Mark a job completed.
	 *
	 * @param int $id Job id.
	 * @return void
	 */
	public function complete( int $id ): void;

	/**
	 * Mark a job failed, incrementing attempts.
	 *
	 * @param int    $id     Job id.
	 * @param string $error  Error message.
	 * @return void
	 */
	public function fail( int $id, string $error ): void;

	/**
	 * Re-queue jobs locked for too long (crash recovery).
	 *
	 * @param int $lock_timeout_seconds Max seconds a lock may live.
	 * @return int Jobs released.
	 */
	public function release_stale_locks( int $lock_timeout_seconds ): int;

	/**
	 * Count pending jobs.
	 *
	 * @return int
	 */
	public function count_pending(): int;

	/**
	 * Prune completed/failed jobs older than cutoff.
	 *
	 * @param string $date Date cutoff.
	 * @return int Rows removed.
	 */
	public function prune( string $date ): int;
}
