<?php
/**
 * Request metric collector with low-overhead sampling.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Metrics;

use Farovation\WpDoctor\Support\Hashing;
use Farovation\WpDoctor\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Collects one row per sampled request and writes it on shutdown. Uses a
 * simple probabilistic sampler: random % of front-end requests, plus always
 * capture REST / aggregate / slow request paths according to settings.
 */
final class RequestMonitor {

	const STARTED_AT = 'fwd_request_started';
	const STARTED_CPU = 'fwd_request_cpu';

	/**
	 * Settings accessor.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Timestamp (hrtime) captured at start.
	 *
	 * @var float|null
	 */
	private $started;

	/**
	 * CPU start seconds.
	 *
	 * @var float
	 */
	private $cpu_start = 0.0;

	/**
	 * Whether we decided this request should be sampled.
	 *
	 * @var bool
	 */
	private $should_sample = false;

	/**
	 * Router.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Start capturing on plugins_loaded.
	 *
	 * @return void
	 */
	public function start(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return; // CLI requests handled via dedicated commands.
		}
		if ( $this->is_healthz_or_internal() ) {
			return;
		}

		$this->started   = microtime( true );
		$this->cpu_start = function_exists( 'sys_getloadavg' ) ? (float) ( sys_getloadavg()[0] ?? 0 ) : 0.0;

		add_action( 'shutdown', array( $this, 'on_shutdown' ), 999 );
		add_action( 'wp_footer', array( $this, 'maybe_admin_only_meta' ), 1 );
	}

	/**
	 * We never sample the plugin's own ping/health endpoints.
	 *
	 * @return bool
	 */
	private function is_healthz_or_internal(): bool {
		$route = $this->request_route();
		return 1 === preg_match( '#^/fwd-healthz#', $route ) || 1 === preg_match( '#^/wp-json/fwd/#', $route );
	}

	/**
	 * Compute the request route (path only, no query).
	 *
	 * @return string
	 */
	public function request_route(): string {
		$path = (string) ( $_SERVER['REQUEST_URI'] ?? '/' );

		// Strip query string.
		$pos = strpos( $path, '?' );
		if ( false !== $pos ) {
			$path = substr( $path, 0, $pos );
		}

		// Ensure it starts with a slash.
		if ( '' === $path || '/' !== $path[0] ) {
			$path = '/' . $path;
		}

		// Truncate very long generated CSV/export routes.
		return mb_substr( $path, 0, 191 );
	}

	/**
	 * Decide whether to sample based on deterministic hash of route so the
	 * same route has consistent behaviour, then apply the configured rate.
	 *
	 * @return bool
	 */
	private function decide_sample(): bool {
		$rate = (float) $this->settings->get( 'sampling_rate', 1 );

		if ( $this->is_slow_candidate() ) {
			// Always record obviously slow requests for diagnosis.
			return true;
		}

		if ( $this->is_admin_request() ) {
			return (bool) $this->settings->get( 'monitor_admin', true );
		}

		if ( $this->is_rest_request() ) {
			return true; // REST aggregates are always monitored.
		}

		if ( $rate <= 0 ) {
			return false;
		}

		// Deterministic per-route+hour hash -> statistically spreads sampling.
		$seed = hash( 'adler32', $this->request_route() . ':' . gmdate( 'YmdH' ) );
		$div  = (int) hexdec( substr( $seed, 0, 4 ) ) % 10000;

		return ( $div / 100 ) < $rate;
	}

	/**
	 * Rest / ajax request detection.
	 *
	 * @return bool
	 */
	private function is_rest_request(): bool {
		$path = $this->request_route();
		return 1 === preg_match( '#^/wp-json/#', $path ) || 1 === preg_match( '#^/wp-admin/admin-ajax\.php#', $path );
	}

	/**
	 * Admin area request.
	 *
	 * @return bool
	 */
	private function is_admin_request(): bool {
		$path = $this->request_route();
		return 1 === preg_match( '#^/wp-admin(?:/|$)#', $path ) || ( defined( 'WP_ADMIN' ) && WP_ADMIN );
	}

	/**
	 * Slow candidate: current time duration already > threshold would exceed
	 * shutdown, so we estimate from query count or a pre-check flag.
	 *
	 * @return bool
	 */
	private function is_slow_candidate(): bool {
		$threshold = (int) $this->settings->get( 'slow_request_ms', 1500 );
			if ( $this->started && ( ( microtime( true ) - $this->started ) * 1000 ) >= $threshold ) {
			return true;
		}
		if ( function_exists( 'did_action' ) ) {
			// Aggregate endpoints and heavy post ID loads.
				if ( is_singular() && 'product' === get_post_field( 'post_type' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Optionally inject a tiny meta tag for admins only (proves monitor
	 * ran for a request) — harmless and only for logged-in admins.
	 *
	 * @return void
	 */
	public function maybe_admin_only_meta(): void {
		if ( current_user_can( 'manage_options' ) && ( defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ) ) {
			echo "<!-- fwd-monitor:ok -->\n";
		}
	}

	/**
	 * Persist the sampled metric row on shutdown.
	 *
	 * @return void
	 */
	public function on_shutdown(): void {
		if ( ! $this->started ) {
			return;
		}

		$should = $this->should_sample;
		if ( ! $should && ! is_admin() ) {
			$should = $this->decide_sample();
		}
		if ( ! $should ) {
			return;
		}

		$duration_ms = (int) round( ( microtime( true ) - $this->started ) * 1000 );
		$threshold   = (int) $this->settings->get( 'slow_request_ms', 1500 );
		if ( $duration_ms < $threshold && ! $this->is_rest_request() ) {
			// Only persist when useful: keep table small.
			if ( ! $this->is_admin_request() && ! $this->is_rest_request() ) {
				return;
			}
		}

		$wpdb = $this->wpdb();
		if ( ! $wpdb ) {
			return;
		}

		$query_count = 0;
		$query_time  = 0;
				if ( function_exists( 'did_action' ) && $wpdb ) {
			$query_count = (int) $wpdb->num_queries;
		}

		$status = http_response_code();
		if ( ! is_int( $status ) || 0 === $status ) {
			$status = 200;
		}

		$row = array(
			'request_type'      => $this->request_type(),
			'route'             => $this->request_route(),
			'plugin_slug'       => $this->detect_plugin_slug(),
			'theme_slug'        => $this->detect_theme_slug(),
			'http_status'       => $status,
			'duration_ms'       => $duration_ms,
			'cpu_ms'            => 0,
			'memory_peak_bytes' => (int) memory_get_peak_usage( true ),
			'query_count'       => $query_count,
			'query_time_ms'     => 0,
			'user_agent_hash'   => Hashing::hash_id( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ),
			'ip_hash'           => Hashing::hash_id( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ),
		);

		$repo = $this->metrics_repository();
		if ( $repo ) {
			$repo->insert( $row );
		}
	}

	/**
	 * Classify the request type.
	 *
	 * @return string
	 */
	private function request_type(): string {
		$route = $this->request_route();

		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return 'cron';
		}
		if ( 1 === preg_match( '#^/wp-json/#', $route ) ) {
			return 'rest';
		}
		if ( 1 === preg_match( '#/wp-admin/admin-ajax\.php#', $route ) ) {
			return 'ajax';
		}
		if ( 1 === preg_match( '#/xmlrpc\.php(?:$|\?)#', $route ) ) {
			return 'xmlrpc';
		}
		return 'html';
	}

	/**
	 * Best-effort attribute a heavy request to a plugin by inspecting the
	 * common perf suspect list. Purely heuristic.
	 *
	 * @return string
	 */
	private function detect_plugin_slug(): string {
		if ( function_exists( 'did_action' ) && did_action( 'rest_api_init' ) ) {
			if ( class_exists( 'WooCommerce' ) ) {
				return 'woocommerce';
			}
		}
		return '';
	}

	/**
	 * Current theme slug.
	 *
	 * @return string
	 */
	private function detect_theme_slug(): string {
		$theme = wp_get_theme();
		return $theme && $theme->exists() ? (string) $theme->get_template() : '';
	}

	/**
	 * $wpdb accessor for test injectability.
	 *
	 * @return \wpdb|null
	 */
	protected function wpdb() {
		global $wpdb;
		if ( ! $wpdb instanceof \wpdb ) {
			return null;
		}
		return $wpdb;
	}

	/**
	 * Metrics repository accessor (subclass/tests may override).
	 *
	 * @return \Farovation\WpDoctor\Contracts\MetricsRepository|null
	 */
	protected function metrics_repository() {
		static $repo = null;
		if ( null === $repo ) {
			$repo = new \Farovation\WpDoctor\Database\MetricsRepository();
		}
		return $repo;
	}
}
