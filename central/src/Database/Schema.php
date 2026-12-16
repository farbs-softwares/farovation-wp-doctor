<?php
/**
 * Central database schema.
 *
 * @package Farovation_WpDoctor_Central
 */

namespace Farovation\WpDoctor\Central\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the central tables: registered sites and report history.
 */
final class Schema {

	const VERSION = '1.0.0';

	/**
	 * Install tables.
	 *
	 * @return true
	 */
	public function install() {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset_collate = $wpdb->get_charset_collate();

		dbDelta( $this->sites_sql( $charset_collate ) );
		dbDelta( $this->reports_sql( $charset_collate ) );

		update_option( 'fwd_central_db_version', self::VERSION, false );

		return true;
	}

	/**
	 * Sites table name.
	 *
	 * @return string
	 */
	public function sites_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'fwd_central_sites';
	}

	/**
	 * Reports table name.
	 *
	 * @return string
	 */
	public function reports_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'fwd_central_reports';
	}

	/**
	 * SQL for sites.
	 *
	 * @param string $collate Collate.
	 * @return string
	 */
	private function sites_sql( string $collate ): string {
		return sprintf(
			"CREATE TABLE %s (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				site_id varchar(64) NOT NULL,
				site_url varchar(191) NOT NULL,
				label varchar(191) NOT NULL DEFAULT '',
				api_key char(64) NOT NULL DEFAULT '',
				active tinyint(1) NOT NULL DEFAULT 1,
				last_seen_at datetime NULL,
				last_health int NOT NULL DEFAULT 100,
				last_payload longtext NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY fwd_central_sites_siteid (site_id),
				KEY fwd_central_sites_active (active, last_seen_at)
			) %s;",
			$this->sites_table(),
			$collate
		);
	}

	/**
	 * SQL for report history.
	 *
	 * @param string $collate Collate.
	 * @return string
	 */
	private function reports_sql( string $collate ): string {
		return sprintf(
			"CREATE TABLE %s (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				site_id varchar(64) NOT NULL,
				health_score int NOT NULL DEFAULT 100,
				open_critical int NOT NULL DEFAULT 0,
				open_high int NOT NULL DEFAULT 0,
				open_medium int NOT NULL DEFAULT 0,
				open_total int NOT NULL DEFAULT 0,
				requests_24h int NOT NULL DEFAULT 0,
				wordpress_version varchar(32) NOT NULL DEFAULT '',
				php_version varchar(32) NOT NULL DEFAULT '',
				payload_json longtext NULL,
				received_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY fwd_central_reports_site (site_id, received_at)
			) %s;",
			$this->reports_table(),
			$collate
		);
	}
}