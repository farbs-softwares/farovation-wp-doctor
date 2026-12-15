<?php
/**
 * Database schema: registers and creates the plugin tables.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Database;

use Farovation\WpDoctor\Support\Fingerprint;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the four plugin tables with dbDelta.
 */
final class Schema {

	const VERSION = '1.0.0';
	const PREFIX  = 'fwd_';

	/**
	 * Install/upgrade all tables. Wraps the per-table create calls in a
	 * single dbDelta run.
	 *
	 * @return true|WP_Error
	 */
	public function install() {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset_collate = $wpdb->get_charset_collate();

		$tables = array(
			$this->table( 'events' )   => $this->events_sql( $charset_collate ),
			$this->table( 'metrics' )  => $this->metrics_sql( $charset_collate ),
			$this->table( 'changes' )  => $this->changes_sql( $charset_collate ),
			$this->table( 'jobs' )     => $this->jobs_sql( $charset_collate ),
		);
		$log['events'] = $this->table( 'events' );
		$log['metrics'] = $this->table( 'metrics' );
		$log['changes'] = $this->table( 'changes' );
		$log['jobs'] = $this->table( 'jobs' );

		// This is a helper variable referenced in tests; keep harmless.
		unset( $log );

		foreach ( $tables as $table => $sql ) {
			dbDelta( $sql );
		}

		update_option( 'fwd_db_version', self::VERSION, false );

		return true;
	}

	/**
	 * Table name with WP prefix.
	 *
	 * @param string $suffix Table short name.
	 * @return string
	 */
	public function table( string $suffix ): string {
		global $wpdb;
		return $wpdb->prefix . self::PREFIX . $suffix;
	}

	/**
	 * SQL for the events table.
	 *
	 * @param string $charset_collate Collation string.
	 * @return string
	 */
	private function events_sql( string $charset_collate ): string {
		return sprintf(
			"CREATE TABLE %s (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				site_id varchar(64) NOT NULL DEFAULT '',
				event_type varchar(120) NOT NULL,
				severity varchar(16) NOT NULL DEFAULT 'medium',
				fingerprint char(64) NOT NULL,
				title varchar(255) NOT NULL,
				summary text NULL,
				evidence_json longtext NULL,
				recommendation_json longtext NULL,
				status varchar(16) NOT NULL DEFAULT 'open',
				first_seen_at datetime NOT NULL,
				last_seen_at datetime NOT NULL,
				occurrence_count bigint(20) unsigned NOT NULL DEFAULT 1,
				resolved_at datetime NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY fwd_events_fp (fingerprint),
				KEY fwd_events_severity (severity),
				KEY fwd_events_status (status),
				KEY fwd_events_type (event_type),
				KEY fwd_events_last_seen (last_seen_at)
			) %s;
			",
			$this->table( 'events' ),
			$charset_collate
		);
	}

	/**
	 * SQL for the metrics table.
	 *
	 * @param string $charset_collate Collation string.
	 * @return string
	 */
	private function metrics_sql( string $charset_collate ): string {
		return sprintf(
			"CREATE TABLE %s (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				request_type varchar(24) NOT NULL DEFAULT 'html',
				route varchar(191) NOT NULL DEFAULT '',
				plugin_slug varchar(120) NOT NULL DEFAULT '',
				theme_slug varchar(120) NOT NULL DEFAULT '',
				http_status int unsigned NOT NULL DEFAULT 200,
				duration_ms int unsigned NOT NULL DEFAULT 0,
				cpu_ms int unsigned NOT NULL DEFAULT 0,
				memory_peak_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
				query_count int unsigned NOT NULL DEFAULT 0,
				query_time_ms int unsigned NOT NULL DEFAULT 0,
				user_agent_hash char(32) NOT NULL DEFAULT '',
				ip_hash char(32) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY fwd_metrics_created (created_at),
				KEY fwd_metrics_route (route, created_at),
				KEY fwd_metrics_type (request_type)
			) %s;
			",
			$this->table( 'metrics' ),
			$charset_collate
		);
	}

	/**
	 * SQL for the changes table.
	 *
	 * @param string $charset_collate Collation string.
	 * @return string
	 */
	private function changes_sql( string $charset_collate ): string {
		return sprintf(
			"CREATE TABLE %s (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				change_type varchar(40) NOT NULL DEFAULT 'file',
				target varchar(191) NOT NULL,
				before_hash char(64) NOT NULL DEFAULT '',
				after_hash char(64) NOT NULL DEFAULT '',
				backup_path varchar(191) NOT NULL DEFAULT '',
				actor varchar(120) NOT NULL DEFAULT 'system',
				status varchar(16) NOT NULL DEFAULT 'applied',
				rollback_data longtext NULL,
				message text NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY fwd_changes_target (target),
				KEY fwd_changes_status (status),
				KEY fwd_changes_created (created_at)
			) %s;
			",
			$this->table( 'changes' ),
			$charset_collate
		);
	}

	/**
	 * SQL for the jobs table.
	 *
	 * @param string $charset_collate Collation string.
	 * @return string
	 */
	private function jobs_sql( string $charset_collate ): string {
		return sprintf(
			"CREATE TABLE %s (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				job_type varchar(60) NOT NULL,
				payload_json longtext NULL,
				status varchar(16) NOT NULL DEFAULT 'pending',
				attempts int unsigned NOT NULL DEFAULT 0,
				available_at datetime NOT NULL,
				locked_at datetime NULL,
				completed_at datetime NULL,
				error_message text NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY fwd_jobs_status (status, available_at),
				KEY fwd_jobs_created (created_at)
			) %s;
			",
			$this->table( 'jobs' ),
			$charset_collate
		);
	}
}
