<?php
/**
 * Changes repository backed by the wp_fwd_changes table.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Database;

use Farovation\WpDoctor\Contracts\ChangeRepository as ChangeRepositoryInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Database implementation of the changes repository.
 */
final class ChangeRepository implements ChangeRepositoryInterface {

	const TABLE = 'fwd_changes';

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
	public function insert(
		string $change_type,
		string $target,
		string $before_hash,
		string $after_hash,
		string $backup_path,
		string $actor,
		array $rollback_data
	): int {
		global $wpdb;

		$wpdb->insert(
			$this->table(),
			array(
				'change_type'    => sanitize_key( $change_type ),
				'target'         => mb_substr( sanitize_text_field( $target ), 0, 191 ),
				'before_hash'    => preg_replace( '/[^a-f0-9]/', '', strtolower( $before_hash ) ),
				'after_hash'     => preg_replace( '/[^a-f0-9]/', '', strtolower( $after_hash ) ),
				'backup_path'    => mb_substr( sanitize_text_field( $backup_path ), 0, 191 ),
				'actor'          => mb_substr( sanitize_text_field( $actor ), 0, 120 ),
				'status'         => 'applied',
				'rollback_data'  => wp_json_encode( $rollback_data ),
				'created_at'     => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function update_status( int $id, string $status, string $message = '' ): void {
		global $wpdb;
		$wpdb->update(
			$this->table(),
			array(
				'status'  => sanitize_key( $status ),
				'message' => sanitize_textarea_field( $message ),
			),
			array( 'id' => $id )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function mark_rolled_back( int $id, string $rollback_data ): void {
		global $wpdb;
		$wpdb->update(
			$this->table(),
			array(
				'status'        => 'rolled_back',
				'rollback_data' => sanitize_textarea_field( $rollback_data ),
			),
			array( 'id' => $id )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function query( array $filters = array() ): array {
		global $wpdb;

		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $filters['status'] ) ) {
			$where[]  = 'status = %s';
			$values[] = sanitize_key( $filters['status'] );
		}
		if ( ! empty( $filters['target'] ) ) {
			$where[]  = 'target = %s';
			$values[] = $filters['target'];
		}

		$limit  = isset( $filters['limit'] ) ? max( 1, min( 200, (int) $filters['limit'] ) ) : 50;
		$offset = isset( $filters['offset'] ) ? max( 0, (int) $filters['offset'] ) : 0;

		$sql  = 'SELECT * FROM ' . $this->table() . ' WHERE ' . implode( ' AND ', $where );
		$sql .= ' ORDER BY id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $limit/$offset are int-cast, $where is built from prepared placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $values ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function find( int $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d LIMIT 1", $id ) );
		return $row ? $row : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_active_for_target( string $target ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table()} WHERE target = %s AND status = 'applied' ORDER BY id DESC LIMIT 1",
				$target
			)
		);
		return $row ? $row : null;
	}
}
