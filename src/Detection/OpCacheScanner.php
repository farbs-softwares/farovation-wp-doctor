<?php
/**
 * OPcache scanner.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

use Farovation\WpDoctor\Support\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Inspects the OPcache shared memory status via opcache_get_status() and
 * raises alerts for saturation, low hit rates, rising misses and unexpected
 * restarts. Never writes to php.ini from WP context.
 */
final class OpCacheScanner implements Scanner {

	/**
	 * Persisted last snapshot (helps compare misses/restarts over time).
	 */
	const SNAPSHOT_OPTION = 'fwd_opcache_snapshot';

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'opcache';
	}

	/**
	 * {@inheritDoc}
	 */
	public function run( ScanContext $context ): array {
		if ( ! Compat::is_opcache_available() || ! function_exists( 'opcache_get_status' ) ) {
			return array(
				new ScanFinding(
					'opcache/unavailable',
					'info',
					array( 'state' => 'not-loaded' ),
					__( 'OPcache is not enabled on this PHP', 'farovation-wp-doctor' ),
					__( 'OPcache is not loaded. Enabling it typically yields a significant TTFB improvement for WordPress.', 'farovation-wp-doctor' ),
					array( 'state' => 'not-loaded' ),
					array(
						'action' => 'enable-opcache-in-php-ini',
						'risk'   => 'low',
						'fix' => 'opcache-increase',
					)
				),
			);
		}

		$status = opcache_get_status( false );
		if ( ! is_array( $status ) ) {
			return array();
		}

		$memory  = isset( $status['memory_usage'] ) ? $status['memory_usage'] : array();
		$stats   = isset( $status['opcache_statistics'] ) ? $status['opcache_statistics'] : array();
		$conf    = function_exists( 'opcache_get_configuration' ) ? opcache_get_configuration() : array();

		$used_bytes = (int) ( $memory['used_memory'] ?? 0 );
		$free_bytes = (int) ( $memory['free_memory'] ?? 0 );
		$wasted     = (int) ( $memory['wasted_memory'] ?? 0 );

		// The shared segment capacity is the sum of its three regions. This is
		// reliable regardless of the unit returned by opcache_get_configuration()
		// (the directive is reported in bytes, not megabytes).
		$capacity_bytes = $used_bytes + $free_bytes + $wasted;
		if ( $capacity_bytes <= 0 && isset( $conf['directives']['opcache.memory_consumption'] ) ) {
			$capacity_bytes = (int) $conf['directives']['opcache.memory_consumption'];
		}

		$hits = (int) ( $stats['hits'] ?? 0 );
		$miss = (int) ( $stats['misses'] ?? 0 );
		$hit_rate = ( $hits + $miss ) > 0 ? round( $hits / ( $hits + $miss ) * 100, 1 ) : 100.0;

		$restarts = (int) ( $stats['restarts'] ?? 0 );
		$oom_restarts = (int) ( $stats['oom_restarts'] ?? 0 );

		$prev = get_option( self::SNAPSHOT_OPTION, array() );
		if ( ! is_array( $prev ) ) {
			$prev = array();
		}
		update_option( self::SNAPSHOT_OPTION, array(
			'used'    => $used_bytes,
			'free'    => $free_bytes,
			'hits'    => $hits,
			'misses'  => $miss,
			'restart' => $restarts,
			'oom'     => $oom_restarts,
			'time'    => time(),
		), false );

		$findings = array();

		// 1. Memory saturation.
		$free_percent = 100.0;
		if ( $capacity_bytes > 0 ) {
			$free_percent = round( $free_bytes / $capacity_bytes * 100, 1 );
		}

		if ( $free_percent < 5 ) {
			$findings[] = new ScanFinding(
				'opcache/memory_saturation',
				'critical',
				array( 'state' => 'saturated' ),
				__( 'OPcache memory is nearly exhausted', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: 1: free percent, 2: wasted bytes. */
					__( 'Only %1$s percent of the OPcache shared memory is free (%2$s wasted). Expect 5xx and constant re-compilation.', 'farovation-wp-doctor' ),
					$free_percent,
					size_format( $wasted )
				),
				array(
					'capacity'   => $capacity_bytes,
					'used'       => $used_bytes,
					'free'       => $free_bytes,
					'wasted'     => $wasted,
					'free_pct'   => $free_percent,
					'hit_rate'   => $hit_rate,
				),
				array(
					'action' => 'opcache.reclaim-and-trim',
					'risk'   => 'low',
					'fix'    => 'opcache-increase',
					'note'   => __( 'No extra RAM required: restart PHP to reclaim the segment, then reduce the number of PHP files loaded per request. Raising memory is only the last option.', 'farovation-wp-doctor' ),
				)
			);
		}

		// 2. Hit rate too low.
		if ( $hit_rate < 70 ) {
			$findings[] = new ScanFinding(
				'opcache/low_hit_rate',
				'high',
				array( 'state' => 'low-hit-rate' ),
				__( 'OPcache hit rate is below 70 percent', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: 1: hit rate. */
					__( 'OPcache hit rate is %1$s percent. Low hit rates force PHP to recompile files on many requests.', 'farovation-wp-doctor' ),
					$hit_rate
				),
				array( 'hit_rate' => $hit_rate, 'hits' => $hits, 'misses' => $miss ),
				array(
					'action' => 'opcache.tune-and-trim',
					'risk'   => 'low',
					'fix'    => 'opcache-increase',
					'note'   => __( 'Tune OPcache without adding memory: stop file churn (validate_timestamps=0 on production), restart PHP to clear wasted entries, and trim unused plugins/themes.', 'farovation-wp-doctor' ),
				)
			);
		}

		// 3. Rising misses vs previous snapshot.
		if ( empty( $prev ) ) {
			// First run, no comparison.
			return array_merge( $findings, $this->restart_findings( $prev, $restarts, $oom_restarts ) );
		}

		$prev_missing = (int) ( $prev['misses'] ?? 0 );
		$prev_hits    = (int) ( $prev['hits'] ?? 0 );
		$delta_misses = $miss - $prev_missing;
		$delta_hits   = $hits - $prev_hits;
		$delta_total  = $delta_hits + $delta_misses;

		// Compare the hit rate with the previous scan, not with process start:
		// a long-running counter dilutes real regressions.
		$prev_total = $prev_hits + $prev_missing;
		$prev_rate  = $prev_total > 0 ? round( $prev_hits / $prev_total * 100, 1 ) : 100.0;

		$miss_dominant = $delta_total > 0 && ( $delta_misses / $delta_total ) >= 0.5;
		$rate_dropped  = $hit_rate < $prev_rate - 5.0;

		// High miss growth is only meaningful when misses dominate the traffic
		// mix (or the hit rate actually regressed); a busy site generates tens
		// of thousands of misses in an hour without any problem.
		if ( $delta_misses > 1000 && ( $miss_dominant || $rate_dropped ) ) {
			$findings[] = new ScanFinding(
				'opcache/rising_misses',
				'medium',
				array( 'state' => 'rising-misses' ),
				__( 'OPcache misses are rising quickly', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of new misses. */
					__( '%s new OPcache misses since the last scan indicate either low memory or files changing constantly.', 'farovation-wp-doctor' ),
					number_format_i18n( $delta_misses )
				),
				array(
					'new_misses'   => $delta_misses,
					'new_hits'     => $delta_hits,
					'total_misses' => $miss,
					'hit_rate'     => $hit_rate,
					'prev_rate'    => $prev_rate,
				),
				array(
					'action' => 'opcache.stop-file-churn',
					'risk'   => 'low',
					'fix'    => 'opcache-increase',
					'note'   => __( 'Frequently rebuilt content (auto-updates, deploy pipelines) can cause this.', 'farovation-wp-doctor' ),
				)
			);
		}

		return array_merge( $findings, $this->restart_findings( $prev, $restarts, $oom_restarts ) );
	}

	/**
	 * Detect unexpected restarts since the prior snapshot.
	 *
	 * @param array<string,int> $prev Previous snapshot.
	 * @param int               $restarts Current restart counter.
	 * @param int               $oom      Current OOM restarts.
	 * @return ScanFinding[]
	 */
	private function restart_findings( array $prev, int $restarts, int $oom ): array {
		if ( ! isset( $prev['restart'] ) ) {
			return array();
		}

		$delta    = $restarts - (int) $prev['restart'];
		$delta_oom = $oom - (int) ( $prev['oom'] ?? 0 );

		$findings = array();
		if ( $delta_oom > 0 ) {
			$findings[] = new ScanFinding(
				'opcache/oom_restart',
				'critical',
				array( 'state' => 'oom-restart' ),
				__( 'OPcache was restarted out-of-memory', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of restarts. */
					__( 'The OPcache allocation failed %s time(s) — the shared memory segment was reset, flushing all compiled files.', 'farovation-wp-doctor' ),
					number_format_i18n( $delta_oom )
				),
				array( 'oom_restarts_new' => $delta_oom ),
				array(
					'action' => 'opcache.reclaim-and-trim',
					'risk'   => 'low',
					'fix'    => 'opcache-increase',
					'note'   => __( 'Reduce the number of loaded PHP files first; memory increase is only the last resort.', 'farovation-wp-doctor' ),
				)
			);
		} elseif ( $delta > 0 ) {
			$findings[] = new ScanFinding(
				'opcache/unexpected_restart',
				'low',
				array( 'state' => 'unexpected-restart' ),
				__( 'OPcache restarted unexpectedly', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of restarts. */
					__( 'OPcache was restarted %s time(s) since the last check (system or manual reset).', 'farovation-wp-doctor' ),
					number_format_i18n( $delta )
				),
				array( 'restarts_new' => $delta ),
				array(
					'action' => 'opcache.check-host-restart-policy',
					'risk'   => 'low',
					'note'   => __( 'Regular restarts can come from deploy scripts calling opcache_reset().', 'farovation-wp-doctor' ),
				)
			);
		}

		return $findings;
	}
}
