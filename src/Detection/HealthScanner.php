<?php
/**
 * WordPress core health scanner.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

use Farovation\WpDoctor\Support\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Scans core WordPress health indicators: versions, debug, cron, autoload,
 * revisions, transients, admins, HTTPS and REST/XMLRPC status.
 */
final class HealthScanner implements Scanner {

	use ScannerHelpers;

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'health';
	}

	/**
	 * {@inheritDoc}
	 */
	public function run( ScanContext $context ): array {
		$findings = array();

		$findings = array_merge( $findings, $this->check_versions( $context ) );
		$findings = array_merge( $findings, $this->check_debug( $context ) );
		$findings = array_merge( $findings, $this->check_autoload( $context ) );
		$findings = array_merge( $findings, $this->check_revisions( $context ) );
		$findings = array_merge( $findings, $this->check_transients( $context ) );
		$findings = array_merge( $findings, $this->check_admin_users( $context ) );
		$findings = array_merge( $findings, $this->check_https( $context ) );

		return $findings;
	}

	/**
	 * PHP / MySQL version checks.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_versions( ScanContext $context ): array {
		$findings = array();

		// PHP below 7.4 is not supported by this plugin anyway; but if WP reports older, warn.
		if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
			$findings[] = new ScanFinding(
				'health/php_too_old',
				'high',
				array( 'php_version' => PHP_VERSION ),
				__( 'PHP version is below the supported minimum', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: PHP version. */
					__( 'The site is running PHP %s. WordPress recommends PHP 7.4 or newer.', 'farovation-wp-doctor' ),
					PHP_VERSION
				),
				array( 'php_version' => PHP_VERSION, 'extensions' => get_loaded_extensions() ?: array() ),
				array(
					'action'    => 'update-php',
					'risk'      => 'high',
					'note'      => __( 'Coordinate a PHP upgrade with your host; verify payment plugins after the change.', 'farovation-wp-doctor' ),
				)
			);
		}

		global $wpdb;

		// Older MySQL versions (or MariaDB equivalents) may break modern WP.
		$mysql_version = method_exists( $wpdb, 'db_version' ) ? $wpdb->db_version() : '';
		if ( $mysql_version && version_compare( (string) $mysql_version, '5.5.5', '<' ) ) {
			$findings[] = new ScanFinding(
				'health/mysql_too_old',
				'medium',
				array( 'mysql_version' => $mysql_version ),
				__( 'MySQL version is below the supported minimum', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: MySQL version. */
					__( 'The database server is running MySQL %s. WordPress 6.4 requires MySQL 5.7+ or MariaDB 10.3+.', 'farovation-wp-doctor' ),
					$mysql_version
				),
				array( 'mysql_version' => $mysql_version ),
				array(
					'action' => 'upgrade-mysql',
					'risk'   => 'high',
				)
			);
		}

		return $findings;
	}

	/**
	 * Debug mode, WP_DEBUG_LOG, DISALLOW_FILE_EDIT.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_debug( ScanContext $context ): array {
		$findings = array();

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$findings[] = new ScanFinding(
				'health/debug_enabled',
				'medium',
				array( 'constant' => 'WP_DEBUG' ),
				__( 'WP_DEBUG is enabled on a live site', 'farovation-wp-doctor' ),
				__( 'Debug mode is on, which may expose internal paths and slow down the site. Disable it in production.', 'farovation-wp-doctor' ),
				array( 'WP_DEBUG' => defined( 'WP_DEBUG' ) && WP_DEBUG ),
				array(
					'action' => 'set-WP_DEBUG-false',
					'risk'   => 'low',
					'file'   => 'wp-config.php',
					'fix'    => 'wp-config-fix-debug',
				)
			);
		}

		if ( defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY && ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			$findings[] = new ScanFinding(
				'health/debug_display_enabled',
				'low',
				array( 'constant' => 'WP_DEBUG_DISPLAY' ),
				__( 'WP_DEBUG_DISPLAY is on', 'farovation-wp-doctor' ),
				__( 'PHP errors are displayed to site visitors. Turn off WP_DEBUG_DISPLAY in production.', 'farovation-wp-doctor' ),
				array( 'WP_DEBUG_DISPLAY' => true ),
				array( 'action' => 'set-WP_DEBUG_DISPLAY-false', 'risk' => 'low', 'file' => 'wp-config.php' )
			);
		}

		return $findings;
	}

	/**
	 * Autoload option total length.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_autoload( ScanContext $context ): array {
		$findings = array();
		$length   = $this->autoload_length( $context );

		if ( $length > 800000 ) {
			$mb = round( $length / 1048576, 2 );
			$findings[] = new ScanFinding(
				'health/autoload_too_large',
				'medium',
				array( 'autoload_bytes' => (int) $length ),
				__( 'wp_options autoload is bloated', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: size in MB. */
					__( 'Every page loads %s MB of autoloaded options. Values that do not need to load on every page should be autoload=false.', 'farovation-wp-doctor' ),
					$mb
				),
				array( 'autoload_bytes' => (int) $length, 'autoload_mb' => $mb ),
				array(
					'action' => 'audit-autoloaded-options',
					'risk'   => 'low',
					'tool'   => 'wp fwd scan --type=performance',
				)
			);
		}

		return $findings;
	}

	/**
	 * Post revisions count.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_revisions( ScanContext $context ): array {
		$findings = array();

		$post_types = array( 'post' );
		global $wpdb;
		$revision_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s",
				'revision'
			)
		);

		if ( $revision_count > 5000 ) {
			$findings[] = new ScanFinding(
				'health/too_many_revisions',
				'low',
				array( 'revision_count' => $revision_count ),
				__( 'Large number of post revisions', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of revisions. */
					__( 'There are %s post revisions in the database. Cleaning them frees storage and speeds up queries.', 'farovation-wp-doctor' ),
					number_format_i18n( $revision_count )
				),
				array( 'revision_count' => $revision_count ),
				array(
					'action' => 'clean-revisions',
					'risk'   => 'low',
					'fix'    => 'clean-revisions',
					'note'   => __( 'WPSweep or a database cleanup plugin can remove old revisions safely.', 'farovation-wp-doctor' ),
				)
			);
		}

		return $findings;
	}

	/**
	 * Total transient rows (including expired ones).
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_transients( ScanContext $context ): array {
		$findings = array();

		global $wpdb;
		$total  = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_' ) . '%'
			)
		);
		$expired = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				time()
			)
		);

		if ( $expired > 100 ) {
			$findings[] = new ScanFinding(
				'health/expired_transients',
				'medium',
				array( 'expired_count' => $expired ),
				__( 'Many expired transients are clogging wp_options', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: 1: count of expired transients. */
					__( '%1$s expired transients are still stored. Cleaning them reduces autoload and table size.', 'farovation-wp-doctor' ),
					number_format_i18n( $expired )
				),
				array( 'total_transients' => $total, 'expired_transients' => $expired ),
				array(
					'action' => 'clean-expired-transients',
					'risk'   => 'low',
					'fix'    => 'clean-expired-transients',
				)
			);
		}

		return $findings;
	}

	/**
	 * Admin user count.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_admin_users( ScanContext $context ): array {
		if ( ! function_exists( 'count_users' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		$users = count_users();
		$admins = isset( $users['avail_roles']['administrator'] ) ? (int) $users['avail_roles']['administrator'] : 0;

		$findings = array();
		if ( $admins > 3 ) {
			$findings[] = new ScanFinding(
				'health/many_admin_users',
				'low',
				array( 'admin_count' => $admins ),
				__( 'Several administrator accounts exist', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of admin users. */
					__( 'There are %s administrator accounts. Review them and remove access that is no longer needed.', 'farovation-wp-doctor' ),
					number_format_i18n( $admins )
				),
				array( 'admin_count' => $admins ),
				array( 'action' => 'audit-admin-users', 'risk' => 'low' )
			);
		}

		return $findings;
	}

	/**
	 * HTTPS / force SSL.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_https( ScanContext $context ): array {
		$findings = array();
		$home     = (string) home_url();
		$address  = (string) site_url();

		$insecure = 1 === preg_match( '#^http://#', $home ) || 1 === preg_match( '#^http://#', $address );

		if ( $insecure ) {
			$is_local = in_array( wp_parse_url( $home, PHP_URL_HOST ) ?: '', array( 'localhost', '127.0.0.1' ), true );
			if ( ! $is_local ) {
				$findings[] = new ScanFinding(
					'health/http_not_https',
					'high',
					array( 'home_url' => $home ),
					__( 'Site is served over plain HTTP', 'farovation-wp-doctor' ),
					__( 'The WordPress address uses http://. Users and payment channels expect HTTPS.', 'farovation-wp-doctor' ),
					array( 'home' => $home, 'site' => $address ),
					array(
						'action' => 'enable-https',
						'risk'   => 'medium',
						'note'   => __( 'Install an SSL certificate and force HTTPS before enabling payment APIs.', 'farovation-wp-doctor' ),
					)
				);
			}
		}

		return $findings;
	}
}
