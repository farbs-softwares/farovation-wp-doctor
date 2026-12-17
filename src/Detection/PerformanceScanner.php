<?php
/**
 * Performance scanner: aggregates request metrics into findings.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the sampled metrics table to detect slow, expensive or error-heavy
 * routes and to rate PHP-FPM/DB health where measurable.
 */
final class PerformanceScanner implements Scanner {

	use ScannerHelpers;

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'performance';
	}

	/**
	 * {@inheritDoc}
	 */
	public function run( ScanContext $context ): array {
		// Shorten windows on cron runs to remain meaningful with 1% sampling.
		$window_minutes = $context->from_cli() ? 1440 : 120; // 24h CLI, 2h cron.
		$since = time() - $window_minutes * MINUTE_IN_SECONDS;

		$findings = array();
		$findings = array_merge( $findings, $this->check_slow_routes( $context, $since ) );
		$findings = array_merge( $findings, $this->check_fivexx( $context, $since ) );

		return $findings;
	}

	/**
	 * Routes whose average duration exceeds the configured threshold.
	 *
	 * @param ScanContext $context Context.
	 * @param int         $since   Unix timestamp.
	 * @return ScanFinding[]
	 */
	private function check_slow_routes( ScanContext $context, int $since ): array {
		$threshold = (int) $context->settings()->get( 'slow_request_ms', 1500 );

		$expensive = $context->metrics()->expensive_routes( $since );

		$findings = array();
		foreach ( $expensive as $row ) {
			$avg = (int) $row->avg_duration_ms;
			if ( $avg < $threshold ) {
				continue;
			}

			$samples = (int) $row->sample_count;

			// Severity scales with both the overshoot and the sample count, so
			// a single sampled request cannot fire a high/critical event.
			$severity = 'medium';
			if ( $avg >= $threshold * 3 && $samples >= 5 ) {
				$severity = 'critical';
			} elseif ( $avg >= $threshold * 2 && $samples >= 2 ) {
				$severity = 'high';
			} elseif ( $samples < 2 ) {
				$severity = 'low';
			}

			$findings[] = new ScanFinding(
				'performance/slow_route',
				$severity,
				array(
					'route'  => (string) $row->route,
					'request_type' => (string) $row->request_type,
				),
				sprintf(
					/* translators: 1: route, 2: average ms. */
					__( 'Slow route: %1$s (avg %2$s ms)', 'farovation-wp-doctor' ),
					(string) $row->route,
					number_format_i18n( $avg )
				),
				sprintf(
					/* translators: 1: average ms, 2: sample count, 3: query count. */
					__( 'This route averages %1$s ms across %2$s samples with ~%3$s DB queries, above the %4$s ms alert threshold.', 'farovation-wp-doctor' ),
					number_format_i18n( $avg ),
					number_format_i18n( $samples ),
					number_format_i18n( (int) $row->avg_query_count ),
					number_format_i18n( $threshold )
				),
				array(
					'route'       => (string) $row->route,
					'request_type' => (string) $row->request_type,
					'avg_ms'      => $avg,
					'max_ms'      => (int) $row->max_duration_ms,
					'samples'     => $samples,
					'avg_queries' => (int) $row->avg_query_count,
					'window_min'  => (int) round( ( time() - $since ) / 60 ),
				),
				array(
					'action' => 'performance.optimize-route',
					'risk'   => 'low',
					'guide'  => 'slow-route',
					'note'   => __( 'Reduce query count and add page/object caching — no extra server resources needed.', 'farovation-wp-doctor' ),
				)
			);
		}

		return $findings;
	}

	/**
	 * Error rate on served requests from metrics.
	 *
	 * @param ScanContext $context Context.
	 * @param int         $since   Unix timestamp.
	 * @return ScanFinding[]
	 */
	private function check_fivexx( ScanContext $context, int $since ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'fwd_metrics';
		$since_sql = gmdate( 'Y-m-d H:i:s', $since );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT route, COUNT(*) AS total,
					SUM(CASE WHEN http_status >= 500 THEN 1 ELSE 0 END) AS fivexx
				 FROM {$table}
				 WHERE created_at >= %s
				 GROUP BY route
				 HAVING fivexx >= 3
				 ORDER BY fivexx DESC LIMIT 10",
				$since_sql
			)
		);

		$total_reqs = $context->metrics()->count( $since );

		$findings = array();
		foreach ( (array) $rows as $row ) {
			$fivexx = (int) $row->fivexx;
			$total  = (int) $row->total;

			$findings[] = new ScanFinding(
				'performance/route_fivexx',
				$fivexx >= 20 ? 'critical' : 'high',
				array( 'route' => (string) $row->route ),
				sprintf(
					/* translators: 1: route, 2: count of 5xx. */
					__( '%2$s server errors on route %1$s', 'farovation-wp-doctor' ),
					(string) $row->route,
					number_format_i18n( $fivexx )
				),
				sprintf(
					/* translators: 1: number of errors, 2: total requests, 3: overall requests. */
					__( '%1$s of %2$s sampled requests returned 5xx on this route (site-wide %3$s sampled requests).', 'farovation-wp-doctor' ),
					number_format_i18n( $fivexx ),
					number_format_i18n( $total ),
					number_format_i18n( $total_reqs )
				),
				array(
					'route'      => (string) $row->route,
					'fivexx'     => $fivexx,
					'total'      => $total,
					'error_rate' => $total > 0 ? round( $fivexx / $total * 100, 1 ) : 0,
					'total_site_requests' => $total_reqs,
				),
				array(
					'action' => 'errors.investigate-route',
					'risk'   => 'medium',
					'note'   => __( 'Check the PHP error log for this route and verify the web server logs (5xx codes indicate fastcgi/pool issues).', 'farovation-wp-doctor' ),
				)
			);
		}

		return $findings;
	}
}
