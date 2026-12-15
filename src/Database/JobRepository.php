<?php
/**
 * Jobs repository backed by the wp_fwd_jobs table.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Database;

use Farovation\WpDoctor\Contracts\JobRepository as JobRepositoryInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Database implementation of the background job queue.
 */
final class JobRepository implements JobRepositoryInterface {

	const TABLE = 'fwd_jobs';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * {@inheritDoc}
	 */
	public function push( string $type, array $payload, int $delay = 0 ): int {
		global $wpdb;

		$wpdb->insert(
			$this->table(),
			array(
				'job_type'      => sanitize_key( $type ),
				'payload_json'  => wp_json_encode( $payload ),
				'status'        => 'pending',
				'attempts'      => 0,
				'available_at'  => gmdate( 'Y-m-d H:i:s', time() + $delay ),
				'locked_at'     => null,
				'completed_at'  => null,
				'error_message' => null,
				'created_at'    => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function claim() {
		global $wpdb;

		// Release stale locks first so crashed runs don't block the queue.
		$this->release_stale_locks( HOUR_IN_SECONDS );

		$now = gmdate( 'Y-m-d H:i:s', time() );

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table()}
				 SET locked_at = %s
				 WHERE id = (
					SELECT id FROM (
						SELECT id FROM {$this->table()}
						WHERE status = 'pending' AND available_at <= %s AND (locked_at IS NULL OR locked_at < %s)
						ORDER BY id ASC LIMIT 1
					) AS eligible
				 )",
				$now,
				$now,
				gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS )
			)
		);

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table()} WHERE locked_at = %s ORDER BY id ASC LIMIT 1",
				$now
			)
		);

		if ( $row ) {
			$decoded = json_decode( (string) $row->payload_json, true );
			$row->payload = is_array( $decoded ) ? $decoded : array();
		}

		return $row ? $row : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function complete( int $id ): void {
		global $wpdb;
		$wpdb->update(
			$this->table(),
			array(
				'status'       => 'completed',
				'locked_at'    => null,
				'completed_at' => gmdate( 'Y-m-d H:i:s', time() ),
			),
			array( 'id' => $id )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function fail( int $id, string $error ): void {
		global $wpdb;
		$wpdb->update(
			$this->table(),
			array(
				'attempts'      => array( 'INCREMENT', 'attempts' ),
				'locked_at'     => null,
				'error_message' => mb_substr( sanitize_textarea_field( $error ), 0, 1000 ),
			),
			array( 'id' => $id )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function release_stale_locks( int $lock_timeout_seconds ): int {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $lock_timeout_seconds );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table()} SET locked_at = NULL WHERE status = 'pending' AND locked_at IS NOT NULL AND locked_at < %s",
				$cutoff
			)
		);
		return (int) $wpdb->rows_affected;
	}

	/**
	 * {@inheritDoc}
	 */
	public function count_pending(): int {
		global $wpdb;
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table()} WHERE status = 'pending'" );
		return (int) $count;
	}

	/**
	 * {@inheritDoc}
	 */
	public function prune( string $date ): int {
		global $wpdb;
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table()} WHERE status IN ('completed','failed') AND created_at < %s",
				$date
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$this->table()} WHERE status IN ('completed','failed') AND created_at < %s",
				$date
			)
		);
		return (int) $count;
	}
}
