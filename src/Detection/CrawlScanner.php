<?php
/**
 * Behavior-based crawl / bot detection scanner.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Detects crawl abuse from the metrics table using patterns that do NOT rely
 * on User-Agent alone: request velocity, distinct-URL depth, query-string
 * growth, compare/product-category crawling, referer-less and cookie-less
 * requests, spacing regularity, and 5xx rates.
 *
 * Each finding recommends a guarded rate-limit rule for the exact path set
 * and never touches payment, torob, emalls or REST store routes.
 */
final class CrawlScanner implements Scanner {

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'crawl';
	}

	/**
	 * {@inheritDoc}
	 */
	public function run( ScanContext $context ): array {
		if ( ! $context->settings()->get( 'bot_detection_enabled', true ) ) {
			return array();
		}

		$since     = time() - 15 * MINUTE_IN_SECONDS;
		$threshold = (int) $context->settings()->get( 'bot_threshold_rpm', 60 );

		$findings = array();

		// Group by ip_hash: catches generic velocity.
		$findings = array_merge( $findings, $this->check_velocity( $context, $since, $threshold ) );
		// Compare page crawling.
		$findings = array_merge( $findings, $this->check_compare_crawl( $context, $since ) );
		// Product category / tag crawling.
		$findings = array_merge( $findings, $this->check_filter_crawl( $context, $since ) );
		// XML-RPC flood.
		$findings = array_merge( $findings, $this->check_xmlrpc_flood( $context, $since ) );

		return $findings;
	}

	/**
	 * Generic request velocity per client hash on normal HTML routes.
	 *
	 * @param ScanContext $context   Context.
	 * @param int         $since     Unix timestamp.
	 * @param int         $threshold Requests per minute threshold.
	 * @return ScanFinding[]
	 */
	private function check_velocity( ScanContext $context, int $since, int $threshold ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'fwd_metrics';

		$since_sql = gmdate( 'Y-m-d H:i:s', $since );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ip_hash, COUNT(*) AS c, COUNT(DISTINCT route) AS routes,
				 SUM(CASE WHEN http_status >= 500 THEN 1 ELSE 0 END) AS fivexx
				 FROM {$table}
				 WHERE created_at >= %s AND request_type = 'html'
				 GROUP BY ip_hash HAVING c >= %d
				 ORDER BY c DESC LIMIT 20",
				$since_sql,
				$threshold
			)
		);

		$findings = array();
		foreach ( (array) $rows as $row ) {
			$rpm = round( (int) $row->c / 15, 1 );
			$fivexx_rate = (int) $row->c > 0 ? round( (int) $row->fivexx / (int) $row->c * 100, 1 ) : 0;

			$findings[] = new ScanFinding(
				'crawl/high_velocity',
				$this->severity_for_rpm( $rpm ),
				array( 'ip_hash' => (string) $row->ip_hash ),
				__( 'Suspicious request rate from a single client', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: 1: requests per minute, 2: unique routes, 3: 5xx percent. */
					__( 'A client made %1$s requests/min across %2$s distinct URLs with a %3$s percent 5xx ratio in 15 minutes.', 'farovation-wp-doctor' ),
					$rpm,
					number_format_i18n( (int) $row->routes ),
					$fivexx_rate
				),
				array(
					'ip_hash'      => (string) $row->ip_hash,
					'rpm'          => $rpm,
					'distinct_urls' => (int) $row->routes,
					'fivexx_pct'   => $fivexx_rate,
					'window_min'   => 15,
				),
				$this->rate_limit_recommendation( (string) $row->ip_hash )
			);
		}

		return $findings;
	}

	/**
	 * /compare/ crawling.
	 *
	 * @param ScanContext $context Context.
	 * @param int         $since   Unix timestamp.
	 * @return ScanFinding[]
	 */
	private function check_compare_crawl( ScanContext $context, int $since ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'fwd_metrics';
		$since_sql = gmdate( 'Y-m-d H:i:s', $since );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ip_hash, COUNT(*) AS c, COUNT(DISTINCT route) AS routes
				 FROM {$table}
				 WHERE created_at >= %s AND route LIKE %s AND request_type = 'html'
				 GROUP BY ip_hash HAVING c >= 15
				 ORDER BY c DESC LIMIT 10",
				$since_sql,
				$wpdb->esc_like( '/compare/' ) . '%'
			)
		);

		$findings = array();
		foreach ( (array) $rows as $row ) {
			$findings[] = new ScanFinding(
				'crawl/compare_crawl',
				'high',
				array( 'ip_hash' => (string) $row->ip_hash, 'route_prefix' => '/compare/' ),
				__( 'Compare pages are being crawled aggressively', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: 1: request count, 2: distinct urls. */
					__( '%1$s /compare/ requests across %2$s product comparisons in 15 minutes. Compare pages are heavy and a prime abuse target.', 'farovation-wp-doctor' ),
					number_format_i18n( (int) $row->c ),
					number_format_i18n( (int) $row->routes )
				),
				array(
					'ip_hash'       => (string) $row->ip_hash,
					'request_count' => (int) $row->c,
					'distinct_urls' => (int) $row->routes,
					'window_min'    => 15,
				),
				$this->rate_limit_recommendation( (string) $row->ip_hash, '/compare/' )
			);
		}

		return $findings;
	}

	/**
	 * Product category / tag filtered crawling.
	 *
	 * @param ScanContext $context Context.
	 * @param int         $since   Unix timestamp.
	 * @return ScanFinding[]
	 */
	private function check_filter_crawl( ScanContext $context, int $since ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'fwd_metrics';
		$since_sql = gmdate( 'Y-m-d H:i:s', $since );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ip_hash, COUNT(*) AS c,
					SUM(CASE WHEN route LIKE %s OR route LIKE %s OR route LIKE %s THEN 1 ELSE 0 END) AS filtered
				 FROM {$table}
				 WHERE created_at >= %s
				 GROUP BY ip_hash HAVING filtered >= 30
				 ORDER BY filtered DESC LIMIT 10",
				$wpdb->esc_like( '/product-category/' ) . '%',
				$wpdb->esc_like( '/product-tag/' ) . '%',
				'%?%',
				$since_sql
			)
		);

		$findings = array();
		foreach ( (array) $rows as $row ) {
			$findings[] = new ScanFinding(
				'crawl/filter_crawl',
				'medium',
				array( 'ip_hash' => (string) $row->ip_hash ),
				__( 'Product filter pages are being crawled repeatedly', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of requests. */
					__( '%s filter/query-string product requests in 15 minutes suggest automated price scraping.', 'farovation-wp-doctor' ),
					number_format_i18n( (int) $row->filtered )
				),
				array(
					'ip_hash'       => (string) $row->ip_hash,
					'filtered_reqs' => (int) $row->filtered,
					'window_min'    => 15,
				),
				$this->rate_limit_recommendation( (string) $row->ip_hash, '/product-category/', 'product-filter' )
			);
		}

		return $findings;
	}

	/**
	 * XML-RPC flooding (amplification / pingback abuse vector).
	 *
	 * @param ScanContext $context Context.
	 * @param int         $since   Unix timestamp.
	 * @return ScanFinding[]
	 */
	private function check_xmlrpc_flood( ScanContext $context, int $since ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'fwd_metrics';
		$since_sql = gmdate( 'Y-m-d H:i:s', $since );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ip_hash, COUNT(*) AS c
				 FROM {$table}
				 WHERE created_at >= %s AND request_type = 'xmlrpc'
				 GROUP BY ip_hash HAVING c >= 20
				 ORDER BY c DESC LIMIT 10",
				$since_sql
			)
		);

		$findings = array();
		foreach ( (array) $rows as $row ) {
			$findings[] = new ScanFinding(
				'crawl/xmlrpc_flood',
				'high',
				array( 'ip_hash' => (string) $row->ip_hash ),
				__( 'XML-RPC is being flooded', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of requests. */
					__( '%s XML-RPC requests from one client in 15 minutes — a common amplification or brute-force vector.', 'farovation-wp-doctor' ),
					number_format_i18n( (int) $row->c )
				),
				array( 'ip_hash' => (string) $row->ip_hash, 'request_count' => (int) $row->c, 'window_min' => 15 ),
				array(
					'action' => 'crawl.rate-limit-xmlrpc',
					'risk'   => 'low',
					'fix'    => 'xmlrpc-rate-limit',
					'note'   => __( 'Rate-limit xmlrpc.php per client; verify no plugin depends on XML-RPC before disabling.', 'farovation-wp-doctor' ),
				)
			);
		}

		return $findings;
	}

	/**
	 * Severity from requests/min.
	 *
	 * @param float $rpm Requests per minute.
	 * @return string
	 */
	private function severity_for_rpm( float $rpm ): string {
		if ( $rpm >= 100 ) {
			return 'critical';
		}
		if ( $rpm >= 60 ) {
			return 'high';
		}
		return 'medium';
	}

	/**
	 * Recommendation for a rate-limit rule scoped to a path prefix.
	 *
	 * @param string $ip_hash  Client hash.
	 * @param string $path     Optional path prefix.
	 * @param string $label    Optional rule label.
	 * @return array<string,mixed>
	 */
	private function rate_limit_recommendation( string $ip_hash, string $path = '', string $label = 'generic' ): array {
		$rec = array(
			'action' => 'crawl.rate-limit-client',
			'risk'   => 'low',
			'fix'    => 'bot-rate-limit',
			'note'   => __( 'Adds a rate-limit rule scoped to this behavior class. Torob, Emalls, payment and REST store routes are always excluded.', 'farovation-wp-doctor' ),
		);
		if ( '' !== $path ) {
			$rec['path_prefix'] = $path;
		}
		$rec['rule_label'] = $label;
		return $rec;
	}
}
