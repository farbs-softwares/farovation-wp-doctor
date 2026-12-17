<?php
/**
 * Central reporting client: HMAC-signed site reports.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Integrations;

use Farovation\WpDoctor\Contracts\EventRepository;
use Farovation\WpDoctor\Contracts\MetricsRepository;
use Farovation\WpDoctor\Health\HealthScore;
use Farovation\WpDoctor\Logging\Logger;
use Farovation\WpDoctor\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Sends signed, replay-protected status reports to an optional central
 * WordPress install (doctor.example.com). NEVER includes order content,
 * passwords, tokens or raw IP addresses.
 */
final class CentralReporter {

	const HMAC_TIME_TOLERANCE = 300; // 5 minutes.

	/**
	 * Option holding the outcome of the last report attempt (shown in the
	 * Settings page and in `wp fwd central-test`).
	 */
	const LAST_RESULT_OPTION = 'fwd_central_last_result';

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
	 * @param HealthScore       $health   Health.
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
	 * Whether central reporting is configured.
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return (bool) $this->settings->get( 'central_enabled', false )
			&& is_string( $this->settings->get( 'central_url', '' ) )
			&& '' !== (string) $this->settings->get( 'central_url', '' )
			&& is_string( $this->settings->get( 'central_site_id', '' ) )
			&& '' !== (string) $this->settings->get( 'central_site_id', '' )
			&& is_string( $this->settings->get( 'central_site_key', '' ) )
			&& '' !== (string) $this->settings->get( 'central_site_key', '' );
	}

	/**
	 * Send a signed report now. Never blocks beyond the HTTP timeout.
	 *
	 * Every attempt is logged (without secrets) to wp-content/uploads/fwd/logs
	 * and the outcome is stored in the LAST_RESULT_OPTION for the Settings page.
	 *
	 * @return array{ok:bool,http_code:int,error:string,body:string,url:string,time:int,site_id:string}
	 */
	public function report(): array {
		$started = time();
		$agent   = 'Farovation-WP-Doctor/' . ( defined( 'FAROVATION_WP_DOCTOR_VERSION' ) ? FAROVATION_WP_DOCTOR_VERSION : '1.0.0' ) . '; ' . home_url();

		if ( ! $this->enabled() ) {
			// Name every missing piece so misconfiguration is obvious.
			$missing = array();
			if ( ! $this->settings->get( 'central_enabled', false ) ) {
				$missing[] = __( 'Central reporting is disabled', 'farovation-wp-doctor' );
			}
			if ( '' === (string) $this->settings->get( 'central_url', '' ) ) {
				$missing[] = __( 'Central URL is empty', 'farovation-wp-doctor' );
			}
			if ( '' === (string) $this->settings->get( 'central_site_id', '' ) ) {
				$missing[] = __( 'Site id is empty', 'farovation-wp-doctor' );
			}
			if ( '' === (string) $this->settings->get( 'central_site_key', '' ) ) {
				$missing[] = __( 'Shared site key is empty', 'farovation-wp-doctor' );
			}

			$result = array(
				'ok'        => false,
				'http_code' => 0,
				'error'     => implode( ' — ', $missing ) . '. ' . __( 'Enable central reporting and fill URL / Site id / Shared key, then save.', 'farovation-wp-doctor' ),
				'body'      => '',
				'url'       => '',
				'time'      => $started,
				'site_id'   => (string) $this->settings->get( 'central_site_id', '' ),
			);
			self::record_result( $result );
			return $result;
		}

		$payload = $this->payload();
		$base    = untrailingslashit( (string) $this->settings->get( 'central_url', '' ) );

		// Primary REST route, then the ?rest_route= form as a fallback for
		// installs without pretty permalinks or with blocked /wp-json rewrites.
		$urls = array(
			$base . '/wp-json/fwd-central/v1/reports',
			add_query_arg( 'rest_route', '/fwd-central/v1/reports', trailingslashit( $base ) ),
		);

		$headers = array(
			'Content-Type'    => 'application/json',
			'Accept'          => 'application/json',
			'User-Agent'      => $agent,
			'X-FWD-Timestamp' => (string) $payload['generated_at'],
			'X-FWD-Nonce'     => (string) $payload['nonce'],
			'X-FWD-Signature' => $this->sign( $payload ),
		);

		$body = wp_json_encode( $payload );

		$result = array(
			'ok'        => false,
			'http_code' => 0,
			'error'     => '',
			'body'      => '',
			'url'       => '',
			'time'      => $started,
			'site_id'   => (string) $payload['site_id'],
		);

		foreach ( $urls as $index => $url ) {
			$result['url'] = $url;

			$response = wp_remote_post(
				$url,
				array(
					'timeout'     => 15,
					// A signed POST must never be re-sent as GET by a redirect:
					// stop at the 3xx so we can report the final URL instead.
					'redirection' => 0,
					'headers'     => $headers,
					'body'        => $body,
				)
			);

			if ( is_wp_error( $response ) ) {
				$result['error'] = $response->get_error_message();
				$result['body']  = '';
			} else {
				$result['http_code'] = (int) wp_remote_retrieve_response_code( $response );
				$result['body']      = self::excerpt( (string) wp_remote_retrieve_body( $response ) );
				$result['error']     = '';
				$result['ok']        = ( $result['http_code'] >= 200 && $result['http_code'] < 300 );

				if ( $result['ok'] ) {
					break;
				}

				// Retry only with the query-string route when the REST route
				// itself was not resolved, otherwise keep the real error.
				if ( 0 === $index && in_array( $result['http_code'], array( 404, 405 ), true ) ) {
					continue;
				}
				break;
			}
		}

		if ( $result['ok'] ) {
			Logger::info(
				'Central report accepted',
				array(
					'url'       => $result['url'],
					'http_code' => $result['http_code'],
					'site_id'   => $result['site_id'],
				)
			);
		} else {
			Logger::warning(
				'Central report failed',
				array(
					'url'       => $result['url'],
					'http_code' => $result['http_code'],
					'error'     => $result['error'],
					'body'      => $result['body'],
					'site_id'   => $result['site_id'],
				)
			);
		}

		self::record_result( $result );

		return $result;
	}

	/**
	 * Last report attempt result (empty array when never attempted).
	 *
	 * @return array<string,mixed>
	 */
	public static function last_result(): array {
		$result = get_option( self::LAST_RESULT_OPTION, array() );
		return is_array( $result ) ? $result : array();
	}

	/**
	 * Persist the result of an attempt.
	 *
	 * Identical successful results are not rewritten, so an hourly reporting
	 * schedule does not churn the options table; failures and recoveries are
	 * always recorded.
	 *
	 * @param array<string,mixed> $result Result.
	 * @return void
	 */
	private static function record_result( array $result ): void {
		$prev = get_option( self::LAST_RESULT_OPTION, array() );
		$now_ok = (bool) ( $result['ok'] ?? false );
		if (
			$now_ok
			&& is_array( $prev )
			&& (bool) ( $prev['ok'] ?? false )
			&& isset( $prev['http_code'] )
			&& (int) ( $result['http_code'] ?? 0 ) === (int) $prev['http_code']
			&& isset( $prev['url'] )
			&& (string) ( $result['url'] ?? '' ) === (string) $prev['url']
		) {
			return;
		}

		update_option( self::LAST_RESULT_OPTION, $result, false );
	}

	/**
	 * Short plain-text excerpt of an HTTP response body.
	 *
	 * @param string $body Raw body.
	 * @return string
	 */
	private static function excerpt( string $body ): string {
		$body = wp_strip_all_tags( $body );
		$body = trim( (string) preg_replace( '/\s+/', ' ', $body ) );
		return mb_substr( $body, 0, 500 );
	}

	/**
	 * Build the signed payload (always safe fields only).
	 *
	 * @return array<string,mixed>
	 */
	public function payload(): array {
		$site_id = (string) $this->settings->get( 'central_site_id', '' );
		if ( '' === $site_id ) {
			$site_id = md5( (string) home_url() );
			$this->settings->set( array( 'central_site_id' => $site_id ) );
		}

		$since = time() - DAY_IN_SECONDS;

		$recent_events = array();
		$open_events = $this->events->query( array( 'status' => 'open', 'limit' => 20 ) );
		foreach ( $open_events as $ev ) {
			$recent_events[] = array(
				'id'       => (int) $ev->id,
				'severity' => (string) $ev->severity,
				'title'    => (string) $ev->title,
				'type'     => (string) $ev->event_type,
			);
		}

		return array(
			'site_id'           => $site_id,
			'site_url'          => home_url(),
			'plugin_version'    => defined( 'FAROVATION_WP_DOCTOR_VERSION' ) ? FAROVATION_WP_DOCTOR_VERSION : '1.0.0',
			'wordpress_version' => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '',
			'php_version'       => PHP_VERSION,
			'health_score'      => $this->health->score(),
			'open_events'       => array(
				'critical' => $this->events->count_open( 'critical' ),
				'high'     => $this->events->count_open( 'high' ),
				'medium'   => $this->events->count_open( 'medium' ),
				'total'    => $this->events->count_open(),
			),
			'recent_events'     => $recent_events,
			'metrics_summary'   => array(
				'requests_24h' => $this->metrics->count( $since ),
				'expensive_routes' => array_slice(
					array_map(
						static function ( $r ) {
							return array(
								'route' => (string) $r->route,
								'avg_ms' => (int) $r->avg_duration_ms,
							);
						},
						$this->metrics->expensive_routes( $since )
					),
					0,
					10
				),
			),
			'service_status'    => array(
				'protected_paths' => (array) get_option( 'fwd_protected_paths', array() ),
			),
			'changes_summary'   => array(),
			'generated_at'      => time(),
			'nonce'             => bin2hex( random_bytes( 12 ) ),
		);
	}

	/**
	 * HMAC-SHA256 signature over a canonical JSON of the payload.
	 * Uses the shared site key; enabled() guarantees it is set.
	 *
	 * @param array<string,mixed> $payload Payload.
	 * @return string
	 */
	private function sign( array $payload ): string {
		$secret = (string) $this->settings->get( 'central_site_key', '' );
		$body   = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES );
		return hash_hmac( 'sha256', (string) $body . '|' . $payload['generated_at'] . '|' . $payload['nonce'], $secret );
	}
}
