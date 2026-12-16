<?php
/**
 * Central report-history repository.
 *
 * @package Farovation_WpDoctor_Central
 */

namespace Farovation\WpDoctor\Central\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Stores each received report so every site's health trend is available.
 */
final class ReportRepository {

	/**
	 * Insert a report row.
	 *
	 * @param string             $site_id Site id.
	 * @param int                $health  Health score.
	 * @param array<string,mixed> $payload Full payload.
	 * @return void
	 */
	public function insert( string $site_id, int $health, array $payload ): void {
		global $wpdb;
		$table = ( new Schema() )->reports_table();

		$open = isset( $payload['open_events'] ) && is_array( $payload['open_events'] )
			? $payload['open_events']
			: array();

		$wpdb->insert(
			$table,
			array(
				'site_id'            => sanitize_key( $site_id ),
				'health_score'       => max( 0, min( 100, $health ) ),
				'open_critical'      => (int) ( $open['critical'] ?? 0 ),
				'open_high'          => (int) ( $open['high'] ?? 0 ),
				'open_medium'        => (int) ( $open['medium'] ?? 0 ),
				'open_total'         => (int) ( $open['total'] ?? 0 ),
				'requests_24h'       => isset( $payload['metrics_summary']['requests_24h'] ) ? (int) $payload['metrics_summary']['requests_24h'] : 0,
				'wordpress_version'  => isset( $payload['wordpress_version'] ) ? substr( (string) $payload['wordpress_version'], 0, 32 ) : '',
				'php_version'        => isset( $payload['php_version'] ) ? substr( (string) $payload['php_version'], 0, 32 ) : '',
				'payload_json'       => wp_json_encode( $payload ),
				'received_at'        => current_time( 'mysql', true ),
			),
			array( '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Last N reports for a site (most recent first).
	 *
	 * @param string $site_id Site id.
	 * @param int    $limit   Count.
	 * @return object[]
	 */
	public function recent( string $site_id, int $limit = 30 ): array {
		global $wpdb;
		$table = ( new Schema() )->reports_table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE site_id = %s ORDER BY received_at DESC LIMIT %d",
				$site_id,
				max( 1, min( 500, $limit ) )
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Latest report for a site.
	 *
	 * @param string $site_id Site id.
	 * @return object|null
	 */
	public function latest( string $site_id ) {
		$rows = $this->recent( $site_id, 1 );
		return ! empty( $rows ) ? $rows[0] : null;
	}

	/**
	 * Prune old reports (retention).
	 *
	 * @param int $days Days to keep.
	 * @return int Rows removed.
	 */
	public function prune( int $days = 90 ): int {
		global $wpdb;
		$table = ( new Schema() )->reports_table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE received_at < %s", $cutoff ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE received_at < %s", $cutoff ) );
		return $count;
	}
}