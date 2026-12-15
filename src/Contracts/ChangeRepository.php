<?php
/**
 * Changes data-access interface.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Contracts;

/**
 * Persistence contract for applied modifications (auto-fixes).
 */
interface ChangeRepository {

	/**
	 * Record a new change.
	 *
	 * @param string       $change_type   e.g. file|option|cron.
	 * @param string       $target        Target path/name.
	 * @param string       $before_hash   Hash before change.
	 * @param string       $after_hash    Hash after change.
	 * @param string       $backup_path   Backup file path.
	 * @param string       $actor         User login or system.
	 * @param array<mixed> $rollback_data Extra data needed for rollback.
	 * @return int Change id.
	 */
	public function insert(
		string $change_type,
		string $target,
		string $before_hash,
		string $after_hash,
		string $backup_path,
		string $actor,
		array $rollback_data
	): int;

	/**
	 * Update change status/result.
	 *
	 * @param int    $id       Change id.
	 * @param string $status   Status: pending|applied|failed|rolled_back.
	 * @param string $message  Optional message (test result / error).
	 * @return void
	 */
	public function update_status( int $id, string $status, string $message = '' ): void;

	/**
	 * Update rollback result.
	 *
	 * @param int    $id        Change id.
	 * @param string $rollback_data JSON-encoded rollback data.
	 * @return void
	 */
	public function mark_rolled_back( int $id, string $rollback_data ): void;

	/**
	 * List changes.
	 *
	 * @param array<string,mixed> $filters Optional filters.
	 * @return object[] Rows.
	 */
	public function query( array $filters = array() ): array;

	/**
	 * Get a single change.
	 *
	 * @param int $id Change id.
	 * @return object|null
	 */
	public function find( int $id );

	/**
	 * Find a pending-but-identical active change for a target to avoid
	 * stacking duplicate fixes.
	 *
	 * @param string $target Target path/name.
	 * @return object|null
	 */
	public function find_active_for_target( string $target );
}
