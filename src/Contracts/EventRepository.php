<?php
/**
 * Event data-access interface.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Contracts;

/**
 * Persistence contract for detected events.
 */
interface EventRepository {

	/**
	 * Upsert an event by its fingerprint, updating counters and status.
	 *
	 * @param string       $type          Event type.
	 * @param string       $severity      Severity level.
	 * @param string       $fingerprint   Stable fingerprint.
	 * @param string       $title         Human title.
	 * @param string       $summary       Prose summary.
	 * @param array<mixed> $evidence      Evidence payload.
	 * @param array<mixed> $recommendation Recommendation payload.
	 * @return int Event id.
	 */
	public function upsert(
		string $type,
		string $severity,
		string $fingerprint,
		string $title,
		string $summary,
		array $evidence,
		array $recommendation
	): int;

	/**
	 * Find one event by fingerprint.
	 *
	 * @param string $fingerprint Fingerprint.
	 * @return object|null Row as stdClass.
	 */
	public function find_by_fingerprint( string $fingerprint );

	/**
	 * Find one event by id.
	 *
	 * @param int $id Event id.
	 * @return object|null Row as stdClass.
	 */
	public function find( int $id );

	/**
	 * List events with filters.
	 *
	 * @param array<string,mixed> $filters severity|type|status|since|limit.
	 * @return object[] Rows.
	 */
	public function query( array $filters = array() ): array;

	/**
	 * Count open (unresolved) events.
	 *
	 * @param string|null $severity Optional severity filter.
	 * @return int
	 */
	public function count_open( ?string $severity = null ): int;

	/**
	 * Mark an event resolved.
	 *
	 * @param int    $id     Event id.
	 * @param string $reason Optional resolution note.
	 * @return bool
	 */
	public function resolve( int $id, string $reason = '' ): bool;

	/**
	 * Delete events older than the given date (retention).
	 *
	 * @param string $date Date string cutoff.
	 * @return int Rows removed.
	 */
	public function prune( string $date ): int;
}
