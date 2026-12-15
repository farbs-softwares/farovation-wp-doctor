<?php
/**
 * Event repository backed by the wp_fwd_events table.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Database;

use Farovation\WpDoctor\Contracts\EventRepository as EventRepositoryInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Database implementation of the event repository.
 */
final class EventRepository implements EventRepositoryInterface {

	const TABLE = 'fwd_events';

	const TYPES = array(
		'health'       => 'health',
		'performance'  => 'performance',
		'security'     => 'security',
		'woocommerce'  => 'woocommerce',
		'crawl'        => 'crawl',
		'service'      => 'service',
		'opcache'      => 'opcache',
		'cron'         => 'cron',
		'errors'       => 'errors',
		'htaccess'     => 'htaccess',
		'email'        => 'email',
		'system'       => 'system',
	);

	/**
	 * Table name helper.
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
	public function upsert(
		string $type,
		string $severity,
		string $fingerprint,
		string $title,
		string $summary,
		array $evidence,
		array $recommendation
	): int {
		global $wpdb;

		$now = current_time( 'mysql', true );

		$existing = $this->find_by_fingerprint( $fingerprint );

		if ( $existing ) {
			$data = array(
				'severity'         => sanitize_key( $severity ),
				'title'            => sanitize_text_field( $title ),
				'summary'          => sanitize_textarea_field( $summary ),
				'evidence_json'    => wp_json_encode( $this->sanitize_payload( $evidence ) ),
				'recommendation_json' => wp_json_encode( $this->sanitize_payload( $recommendation ) ),
				'last_seen_at'     => $now,
				'occurrence_count' => ( (int) $existing->occurrence_count ) + 1,
				'updated_at'       => $now,
			);
			$wpdb->update(
				$this->table(),
				$data,
				array( 'id' => (int) $existing->id )
			);
			return (int) $existing->id;
		}

		$wpdb->insert(
			$this->table(),
			array(
				'site_id'             => get_option( 'fwd_site_id', md5( (string) home_url() ) ),
				'event_type'          => sanitize_key( $type ),
				'severity'            => sanitize_key( $severity ),
				'fingerprint'         => $this->sanitize_fingerprint( $fingerprint ),
				'title'               => sanitize_text_field( $title ),
				'summary'             => sanitize_textarea_field( $summary ),
				'evidence_json'       => wp_json_encode( $this->sanitize_payload( $evidence ) ),
				'recommendation_json' => wp_json_encode( $this->sanitize_payload( $recommendation ) ),
				'status'              => 'open',
				'first_seen_at'       => $now,
				'last_seen_at'        => $now,
				'occurrence_count'    => 1,
				'resolved_at'         => null,
				'created_at'          => $now,
				'updated_at'          => $now,
			),
			array(
				'%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s',
				'%s', '%s', '%s', '%d', '%s', '%s', '%s',
			)
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_by_fingerprint( string $fingerprint ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table()} WHERE fingerprint = %s LIMIT 1",
				$this->sanitize_fingerprint( $fingerprint )
			)
		);
		return $row ? $row : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find( int $id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table()} WHERE id = %d LIMIT 1",
				$id
			)
		);
		return $row ? $row : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function query( array $filters = array() ): array {
		global $wpdb;

		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $filters['severity'] ) ) {
			$where[] = 'severity = %s';
			$values[] = sanitize_key( $filters['severity'] );
		}
		if ( ! empty( $filters['type'] ) ) {
			$where[] = 'event_type = %s';
			$values[] = sanitize_key( $filters['type'] );
		}
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], array( 'open', 'resolved' ), true ) ) {
			$where[] = 'status = %s';
			$values[] = sanitize_key( $filters['status'] );
		}
		if ( ! empty( $filters['search'] ) ) {
			$where[] = '(title LIKE %s OR summary LIKE %s)';
			$values[] = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
			$values[] = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
		}
		if ( ! empty( $filters['since'] ) ) {
			$where[] = 'last_seen_at >= %s';
			$values[] = $filters['since'];
		}

		$limit = isset( $filters['limit'] ) ? max( 1, min( 200, (int) $filters['limit'] ) ) : 50;
		$offset = isset( $filters['offset'] ) ? max( 0, (int) $filters['offset'] ) : 0;

		$sql = 'SELECT * FROM ' . $this->table() . ' WHERE ' . implode( ' AND ', $where );
		$sql .= ' ORDER BY ' . ( in_array( $filters['order_by'] ?? '', array( 'severity', 'first_seen_at', 'last_seen_at', 'occurrence_count' ), true ) ? sanitize_key( $filters['order_by'] ) : 'last_seen_at' ) . ' DESC';
		$sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- DYNAMIC parts are allow-listed (order_by) or int-cast (limit/offset); $where uses %s placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $values ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function count_open( ?string $severity = null ): int {
		global $wpdb;
		if ( $severity ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$this->table()} WHERE status = 'open' AND severity = %s",
					sanitize_key( $severity )
				)
			);
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table()} WHERE status = 'open'" );
	}

	/**
	 * {@inheritDoc}
	 */
	public function resolve( int $id, string $reason = '' ): bool {
		global $wpdb;
		$updated = $wpdb->update(
			$this->table(),
			array(
				'status'      => 'resolved',
				'resolved_at' => current_time( 'mysql', true ),
				'updated_at'  => current_time( 'mysql', true ),
				'summary'     => $reason ? trim( $wpdb->prepare( '%s', $reason ) ) : $wpdb->get_var(
					$wpdb->prepare(
						"SELECT summary FROM {$this->table()} WHERE id = %d",
						$id
					)
				),
			),
			array( 'id' => $id )
		);
		return false !== $updated;
	}

	/**
	 * {@inheritDoc}
	 */
	public function prune( string $date ): int {
		global $wpdb;
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE last_seen_at < %s", $date ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table()} WHERE last_seen_at < %s", $date ) );
		return (int) $count;
	}

	/**
	 * Ensure a payload contains only scalars and arrays (no objects/huge depth).
	 *
	 * @param array<mixed> $payload Payload.
	 * @return array<mixed>
	 */
	private function sanitize_payload( array $payload ): array {
		$clean = array();
		foreach ( $payload as $key => $value ) {
			if ( is_scalar( $value ) || null === $value ) {
				$clean[ (string) $key ] = $value;
			} elseif ( is_array( $value ) ) {
				$clean[ (string) $key ] = $this->sanitize_payload( $value );
			} elseif ( is_object( $value ) && method_exists( $value, 'toArray' ) ) {
				$clean[ (string) $key ] = $this->sanitize_payload( $value->toArray() );
			}
		}
		return $clean;
	}

	/**
	 * Force a 64-char hex fingerprint.
	 *
	 * @param string $fingerprint Fingerprint.
	 * @return string
	 */
	private function sanitize_fingerprint( string $fingerprint ): string {
		return preg_replace( '/[^a-f0-9]/', '', strtolower( $fingerprint ) );
	}
}
