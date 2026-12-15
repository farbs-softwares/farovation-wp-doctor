<?php
/**
 * Metrics repository backed by the wp_fwd_metrics table.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Database;

use Farovation\WpDoctor\Contracts\MetricsRepository as MetricsRepositoryInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Database implementation of the metrics repository.
 */
final class MetricsRepository implements MetricsRepositoryInterface {

	const TABLE = 'fwd_metrics';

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
	public function insert( array $row ): void {
		global $wpdb;

		$wpdb->insert(
			$this->table(),
			array(
				'request_type'      => sanitize_key( $row['request_type'] ?? 'html' ),
				'route'             => isset( $row['route'] ) ? mb_substr( (string) $row['route'], 0, 191 ) : '',
				'plugin_slug'       => sanitize_key( $row['plugin_slug'] ?? '' ),
				'theme_slug'        => sanitize_key( $row['theme_slug'] ?? '' ),
				'http_status'       => (int) ( $row['http_status'] ?? 200 ),
				'duration_ms'       => (int) ( $row['duration_ms'] ?? 0 ),
				'cpu_ms'            => (int) ( $row['cpu_ms'] ?? 0 ),
				'memory_peak_bytes' => (int) ( $row['memory_peak_bytes'] ?? 0 ),
				'query_count'       => (int) ( $row['query_count'] ?? 0 ),
				'query_time_ms'     => (int) ( $row['query_time_ms'] ?? 0 ),
				'user_agent_hash'   => $this->limit_hash( $row['user_agent_hash'] ?? '' ),
				'ip_hash'           => $this->limit_hash( $row['ip_hash'] ?? '' ),
				'created_at'        => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function expensive_routes( int $since_ts ): array {
		global $wpdb;

		$since = gmdate( 'Y-m-d H:i:s', $since_ts );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					route,
					request_type,
					COUNT(*) AS sample_count,
					ROUND(AVG(duration_ms)) AS avg_duration_ms,
					MAX(duration_ms) AS max_duration_ms,
					ROUND(AVG(query_count)) AS avg_query_count
				FROM {$this->table()}
				WHERE created_at >= %s AND route <> ''
				GROUP BY route, request_type
				ORDER BY avg_duration_ms DESC
				LIMIT 50",
				$since
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function count( int $since_ts ): int {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', $since_ts );
		$count = $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE created_at >= %s", $since )
		);
		return (int) $count;
	}

	/**
	 * {@inheritDoc}
	 */
	public function slow_rate( int $since_ts, int $threshold_ms ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', $since_ts );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS total,
					SUM(CASE WHEN duration_ms >= %d THEN 1 ELSE 0 END) AS slow
				 FROM {$this->table()} WHERE created_at >= %s",
				$threshold_ms,
				$since
			)
		);
		if ( ! $row ) {
			return (object) array( 'total' => 0, 'slow' => 0 );
		}
		return (object) array( 'total' => (int) $row->total, 'slow' => (int) $row->slow );
	}

	/**
	 * {@inheritDoc}
	 */
	public function prune( string $date ): int {
		global $wpdb;
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE created_at < %s", $date ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table()} WHERE created_at < %s", $date ) );
		return (int) $count;
	}

	/**
	 * Clamp a hash to 32 chars.
	 *
	 * @param string $hash Hash.
	 * @return string
	 */
	private function limit_hash( string $hash ): string {
		return mb_substr( $hash, 0, 32 );
	}
}
