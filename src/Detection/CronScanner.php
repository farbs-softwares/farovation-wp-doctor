<?php
/**
 * Cron health scanner.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Inspects the WP-Cron state: whether cron is disabled, how many events are
 * overdue, whether a real OS cron is configured, and whether wp-cron keeps
 * timing out.
 */
final class CronScanner implements Scanner {

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'cron';
	}

	/**
	 * {@inheritDoc}
	 */
	public function run( ScanContext $context ): array {
		$findings = array();

		$findings = array_merge( $findings, $this->check_disabled( $context ) );
		$findings = array_merge( $findings, $this->check_overdue( $context ) );
		$findings = array_merge( $findings, $this->check_real_cron( $context ) );

		return $findings;
	}

	/**
	 * DISABLE_WP_CRON / constant cron.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_disabled( ScanContext $context ): array {
		$disabled = ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );

		// Detect OS-level cron hitting wp-cron.php: check for crude lock file
		// created by real cron (our plugin writes it via the recommended scheduler).
		$real_cron_detected = get_option( 'fwd_real_cron_marker', 0 );

		$findings = array();

		if ( $disabled && (int) $real_cron_detected < ( time() - 3 * DAY_IN_SECONDS ) ) {
			$findings[] = new ScanFinding(
				'cron/disabled_no_real_cron',
				'critical',
				array( 'state' => 'disabled-no-scheduler' ),
				__( 'WP-Cron is disabled and no OS scheduler is detected', 'farovation-wp-doctor' ),
				__( 'DISABLE_WP_CRON is true but no external scheduler appears to trigger wp-cron.php. Scheduled jobs (backups, emails, WooCommerce) will never run.', 'farovation-wp-doctor' ),
				array( 'DISABLE_WP_CRON' => true, 'last_real_cron' => (int) $real_cron_detected ),
				array(
					'action' => 'cron.add-real-cron',
					'risk'   => 'medium',
					'fix'    => 'add-real-cron',
					'cmd'    => '*/5 * * * * wget -q -O /dev/null ' . home_url( '/wp-cron.php?doing_wp_cron' ),
				)
			);
		} elseif ( $disabled ) {
			$findings[] = new ScanFinding(
				'cron/disabled_with_real_cron',
				'info',
				array( 'state' => 'disabled-scheduler-ok' ),
				__( 'WP-Cron is handled by an OS scheduler', 'farovation-wp-doctor' ),
				__( 'WP-Cron is disabled in wp-config and an external scheduler is triggering it. This is the recommended setup.', 'farovation-wp-doctor' ),
				array( 'DISABLE_WP_CRON' => true ),
				array( 'action' => 'none', 'risk' => 'none' )
			);
		}

		return $findings;
	}

	/**
	 * Overdue cron events count.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_overdue( ScanContext $context ): array {
		$cron = _get_cron_array();
		if ( ! is_array( $cron ) || empty( $cron ) ) {
			return array();
		}

		$now       = time();
		// A few minutes of lateness is normal for WP-Cron (it fires on traffic
		// and on the next request). Only flag events that are clearly stuck.
		$grace     = (int) apply_filters( 'fwd_cron_overdue_grace', 5 * MINUTE_IN_SECONDS );
		$overdue   = 0;
		$oldest_ts = 0;

		foreach ( $cron as $timestamp => $jobs ) {
			if ( (int) $timestamp < ( $now - $grace ) ) {
				$overdue++;
				if ( 0 === $oldest_ts || $timestamp < $oldest_ts ) {
					$oldest_ts = (int) $timestamp;
				}
			}
		}

		$findings = array();
		if ( $overdue > 0 ) {
			$age_minutes = $now > 0 && $oldest_ts > 0 ? round( ( $now - $oldest_ts ) / MINUTE_IN_SECONDS, 1 ) : 0;

			$severity = 'medium';
			if ( $overdue >= 50 || $age_minutes > 60 ) {
				$severity = 'high';
			}

			$findings[] = new ScanFinding(
				'cron/overdue_events',
				$severity,
				array( 'state' => 'overdue' ),
				__( 'Cron events are running late', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: 1: number of overdue events, 2: minutes. */
					__( '%1$s cron event(s) are overdue; the oldest is %2$s minutes behind. Scheduled jobs may be failing or wp-cron may never fire.', 'farovation-wp-doctor' ),
					number_format_i18n( $overdue ),
					$age_minutes
				),
				array( 'overdue' => $overdue, 'oldest_minutes' => $age_minutes ),
				array(
					'action' => 'cron.investigate-overdue',
					'risk'   => 'low',
					'guide'  => 'cron-overdue',
					'tool'   => 'wp cron event list',
				)
			);
		}

		return $findings;
	}

	/**
	 * Whether a real OS cron marker has been updated recently.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_real_cron( ScanContext $context ): array {
		$last_real = (int) get_option( 'fwd_real_cron_marker', 0 );
		$is_disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;

		if ( $is_disabled || $last_real <= 0 ) {
			return array();
		}

		if ( $last_real < ( time() - 2 * DAY_IN_SECONDS ) ) {
			return array(
				new ScanFinding(
					'cron/real_cron_stale',
					'high',
					array( 'state' => 'stale' ),
					__( 'OS-level cron has not run recently', 'farovation-wp-doctor' ),
					__( 'The real scheduler that should trigger wp-cron.php has not reported in over two days.', 'farovation-wp-doctor' ),
					array( 'last_real' => $last_real, 'age_hours' => round( ( time() - $last_real ) / HOUR_IN_SECONDS, 1 ) ),
					array(
						'action' => 'cron.restart-scheduler',
						'risk'   => 'medium',
						'note'   => __( 'Check your host crontab; the lock file may have been cleaned up.', 'farovation-wp-doctor' ),
					)
				),
			);
		}

		return array();
	}
}
