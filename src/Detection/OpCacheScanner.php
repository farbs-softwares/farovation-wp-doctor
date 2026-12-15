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

		$capacity_bytes = isset( $conf['directives']['opcache.memory_consumption'] )
			? (int) $conf['directives']['opcache.memory_consumption'] * 1048576
			: 0;

		$used_bytes = (int) ( $memory['used_memory'] ?? 0 );
		$free_bytes = (int) ( $memory['free_memory'] ?? 0 );
		$wasted     = (int) ( $memory['wasted_memory'] ?? 0 );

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
				array( 'free_percent' => $free_percent ),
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
					'action' => 'opcache.increase-memory',
					'risk'   => 'medium',
					'fix' => 'opcache-increase',
					'note'   => __( 'Requires server admin confirmation; no PHP setting is changed from WordPress.', 'farovation-wp-doctor' ),
				)
			);
		}

		// 2. Hit rate too low.
		if ( $hit_rate < 70 ) {
			$findings[] = new ScanFinding(
				'opcache/low_hit_rate',
				'high',
				array( 'hit_rate' => $hit_rate ),
				__( 'OPcache hit rate is below 70 percent', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: 1: hit rate. */
					__( 'OPcache hit rate is %1$s percent. Low hit rates force PHP to recompile files on many requests.', 'farovation-wp-doctor' ),
					$hit_rate
				),
				array( 'hit_rate' => $hit_rate, 'hits' => $hits, 'misses' => $miss ),
				array(
					'action' => 'opcache.increase-memory',
					'risk'   => 'low',
					'fix' => 'opcache-increase',
				)
			);
		}

		// 3. Rising misses vs previous snapshot.
		if ( empty( $prev ) ) {
			// First run, no comparison.
			return array_merge( $findings, $this->restart_findings( $prev, $restarts, $oom_restarts ) );
		}

		$prev_missing = (int) ( $prev['misses'] ?? 0 );
		$delta_misses = $miss - $prev_missing;
		if ( $delta_misses > 1000 ) {
			$findings[] = new ScanFinding(
				'opcache/rising_misses',
				'medium',
				array( 'delta_misses' => $delta_misses ),
				__( 'OPcache misses are rising quickly', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of new misses. */
					__( '%s new OPcache misses since the last scan indicate either low memory or files changing constantly.', 'farovation-wp-doctor' ),
					number_format_i18n( $delta_misses )
				),
				array( 'new_misses' => $delta_misses, 'total_misses' => $miss ),
				array(
					'action' => 'opcache.investigate-miss-source',
					'risk'   => 'low',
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
				array( 'oom_restarts' => $delta_oom ),
				__( 'OPcache was restarted out-of-memory', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of restarts. */
					__( 'The OPcache allocation failed %s time(s) — the shared memory segment was reset, flushing all compiled files.', 'farovation-wp-doctor' ),
					number_format_i18n( $delta_oom )
				),
				array( 'oom_restarts_new' => $delta_oom ),
				array(
					'action' => 'opcache.increase-memory',
					'risk'   => 'medium',
					'fix' => 'opcache-increase',
				)
			);
		} elseif ( $delta > 0 ) {
			$findings[] = new ScanFinding(
				'opcache/unexpected_restart',
				'low',
				array( 'restarts' => $delta ),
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
