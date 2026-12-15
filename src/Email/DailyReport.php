<?php
/**
 * Daily report assembly.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Email;

use Farovation\WpDoctor\Contracts\EventRepository;
use Farovation\WpDoctor\Contracts\MetricsRepository;
use Farovation\WpDoctor\Health\HealthScore;
use Farovation\WpDoctor\Support\Compat;
use Farovation\WpDoctor\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the daily "status of the site" email sections from the repositories
 * exactly as described in the spec (overall status, new/unresolved issues,
 * slow requests, top routes, bot counts, XML-RPC, torob, Action Scheduler,
 * 5xx, OPcache, changes, priority suggestion).
 */
final class DailyReport {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Events.
	 *
	 * @var EventRepository
	 */
	private $events;

	/**
	 * Metrics.
	 *
	 * @var MetricsRepository
	 */
	private $metrics;

	/**
	 * Health score.
	 *
	 * @var HealthScore
	 */
	private $health;

	/**
	 * Constructor.
	 *
	 * @param Settings          $settings Settings.
	 * @param EventRepository   $events   Events.
	 * @param MetricsRepository $metrics  Metrics.
	 * @param HealthScore       $health   Health score.
	 */
	public function __construct(
		Settings $settings,
		EventRepository $events,
		MetricsRepository $metrics,
		HealthScore $health
	) {
		$this->settings = $settings;
		$this->events   = $events;
		$this->metrics  = $metrics;
		$this->health   = $health;
	}

	/**
	 * Assemble all sections.
	 *
	 * @return array<string,mixed>
	 */
	public function sections(): array {
		$since_day = time() - DAY_IN_SECONDS;

		$critical = $this->events->count_open( 'critical' );
		$high     = $this->events->count_open( 'high' );
		$score    = $this->health->score();

		$slow  = $this->metrics->slow_rate( $since_day, (int) $this->settings->get( 'slow_request_ms', 1500 ) );
		$top   = $this->metrics->expensive_routes( $since_day );
		$count = $this->metrics->count( $since_day );

		// Event-type counts for today.
		$today_events = $this->events->query( array( 'since' => gmdate( 'Y-m-d H:i:s', $since_day ), 'limit' => 100 ) );
		$by_type      = array();
		foreach ( $today_events as $e ) {
			$type = strtok( (string) $e->event_type, '/' ) ?: (string) $e->event_type;
			$by_type[ $type ] = ( (int) ( $by_type[ $type ] ?? 0 ) ) + 1;
		}

		$opcache = array();
		if ( Compat::is_opcache_available() && function_exists( 'opcache_get_status' ) ) {
			$status = opcache_get_status( false );
			if ( is_array( $status ) ) {
				$mem   = $status['memory_usage'] ?? array();
				$stats = $status['opcache_statistics'] ?? array();
				$opcache = array(
					'used'   => size_format( (int) ( $mem['used_memory'] ?? 0 ) ),
					'free'   => size_format( (int) ( $mem['free_memory'] ?? 0 ) ),
					'hit%'   => ( ( (int) ( $stats['hits'] ?? 0 ) + (int) ( $stats['misses'] ?? 0 ) ) > 0 )
						? round( (int) $stats['hits'] / ( (int) $stats['hits'] + (int) $stats['misses'] ) * 100, 1 )
						: 100,
				);
			}
		}

		$has_wc       = Compat::is_woocommerce_active();
		$overall = ( 100 === $score ) ? __( 'Excellent — no open issues', 'farovation-wp-doctor' ) : sprintf(
			/* translators: %d: health score. */
			__( 'Health score %1$d with %2$d critical and %3$d high issues open', 'farovation-wp-doctor' ),
			$score,
			$critical,
			$high
		);

		return array(
			/* translators: section. */
			__( 'Overall status', 'farovation-wp-doctor' )            => $overall,
			/* translators: section. */
			__( 'Open issues (critical/high/medium)', 'farovation-wp-doctor' ) => sprintf(
				'%d / %d / %d',
				$this->events->count_open( 'critical' ),
				$this->events->count_open( 'high' ),
				$this->events->count_open( 'medium' )
			),
			/* translators: section. */
			__( 'Events seen in last 24h by type', 'farovation-wp-doctor' ) => empty( $by_type ) ? '-' : implode( ', ', array_map( static function ( $k, $v ) {
				return $k . ':' . $v;
			}, array_keys( $by_type ), $by_type ) ),
			/* translators: section. */
			__( 'Sampled requests (24h)', 'farovation-wp-doctor' )    => number_format_i18n( $count ),
			/* translators: section. */
			__( 'Slow requests (24h)', 'farovation-wp-doctor' )       => (int) $slow->slow . ' / ' . (int) $slow->total,
			/* translators: section. */
			__( 'Top expensive routes', 'farovation-wp-doctor' )      => empty( $top ) ? '-' : $this->route_summary( $top ),
			/* translators: section. */
			__( 'Bot-like / XML-RPC requests', 'farovation-wp-doctor' ) => number_format_i18n(
				$this->count_requests_of_type( $since_day, 'xmlrpc' )
			) . ' xmlrpc',
			/* translators: section. */
			__( 'Torob/affiliate service', 'farovation-wp-doctor' )  => empty( get_option( 'fwd_protected_paths', array() ) )
				? __( 'not detected this period', 'farovation-wp-doctor' )
				: __( 'active & protected', 'farovation-wp-doctor' ),
			/* translators: section. */
			__( 'WooCommerce', 'farovation-wp-doctor' )               => $has_wc
				? __( 'active, Action Scheduler monitored', 'farovation-wp-doctor' )
				: __( 'not installed', 'farovation-wp-doctor' ),
			/* translators: section. */
			__( '5xx responses (24h)', 'farovation-wp-doctor' )       => number_format_i18n( $this->count_status( $since_day, 500 ) ),
			/* translators: section. */
			__( 'OPcache', 'farovation-wp-doctor' )                   => empty( $opcache ) ? __( 'not available', 'farovation-wp-doctor' ) : wp_json_encode( $opcache ),
			/* translators: section. */
			__( 'Changes applied (24h)', 'farovation-wp-doctor' )     => $this->count_changes_today(),
			/* translators: section. */
			__( 'Priority suggestion', 'farovation-wp-doctor' )       => $this->top_event_title(),
		);
	}

	/**
	 * How many metrics rows in window are of a request type.
	 *
	 * @param int    $since_ts Unix timestamp.
	 * @param string $type     Type.
	 * @return int
	 */
	private function count_requests_of_type( int $since_ts, string $type ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'fwd_metrics';
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE created_at >= %s AND request_type = %s",
				gmdate( 'Y-m-d H:i:s', $since_ts ),
				sanitize_key( $type )
			)
		);
		return $count;
	}

	/**
	 * Count metrics rows with 5xx status.
	 *
	 * @param int $since_ts Unix timestamp.
	 * @param int $status   Status code minimum.
	 * @return int
	 */
	private function count_status( int $since_ts, int $status ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'fwd_metrics';
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE created_at >= %s AND http_status >= %d",
				gmdate( 'Y-m-d H:i:s', $since_ts ),
				$status
			)
		);
	}

	/**
	 * Title of the most severe open event (or 'none').
	 *
	 * @return string
	 */
	private function top_event_title(): string {
		$open = $this->events->query( array( 'status' => 'open', 'limit' => 1, 'order_by' => 'severity' ) );
		$rank = array_flip( array( 'critical', 'high', 'medium', 'low', 'info' ) );

		$best = null;
		foreach ( $open as $e ) {
			$sev = (string) $e->severity;
			if ( null === $best || ( $rank[ $sev ] ?? 9 ) < ( $rank[ (string) $best->severity ] ?? 9 ) ) {
				$best = $e;
			}
		}
		return $best ? (string) $best->title : __( 'No urgent issues', 'farovation-wp-doctor' );
	}

	/**
	 * Compact top-3 route summary string.
	 *
	 * @param object[] $top Route rows.
	 * @return string
	 */
	private function route_summary( array $top ): string {
		$top = array_slice( $top, 0, 3 );
		return implode( '; ', array_map( static function ( $r ) {
			return (string) $r->route . ' (' . (int) $r->avg_duration_ms . 'ms)';
		}, $top ) );
	}

	/**
	 * Changes applied today from the change log.
	 *
	 * @return string
	 */
	private function count_changes_today(): string {
		global $wpdb;
		$table = $wpdb->prefix . 'fwd_changes';
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE created_at >= %s",
				gmdate( 'Y-m-d H:i:s', strtotime( 'today midnight' ) )
			)
		);
		return $count > 0 ? number_format_i18n( $count ) . ' ' . __( 'change(s)', 'farovation-wp-doctor' ) : __( 'none', 'farovation-wp-doctor' );
	}
}
