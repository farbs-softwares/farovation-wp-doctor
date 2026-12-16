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
			&& '' !== (string) $this->settings->get( 'central_url', '' );
	}

	/**
	 * Send a signed report now. Never blocks beyond the HTTP timeout.
	 *
	 * @return array{ok:bool,http_code?:int,error?:string}
	 */
	public function report(): array {
		if ( ! $this->enabled() ) {
			return array( 'ok' => false, 'error' => 'Central reporting disabled.' );
		}

		$payload = $this->payload();
		$url     = untrailingslashit( (string) $this->settings->get( 'central_url', '' ) ) . '/wp-json/fwd-central/v1/reports';

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type'       => 'application/json',
					'X-FWD-Timestamp'    => (string) $payload['generated_at'],
					'X-FWD-Nonce'        => $payload['nonce'],
					'X-FWD-Signature'    => $this->sign( $payload ),
				),
				'body' => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'error' => $response->get_error_message() );
		}

		return array(
			'ok'       => ( 200 <= (int) wp_remote_retrieve_response_code( $response ) && 300 > (int) wp_remote_retrieve_response_code( $response ) ),
			'http_code' => (int) wp_remote_retrieve_response_code( $response ),
		);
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
	 * Uses the shared site key when configured; falls back to the site auth
	 * salt for local-only setups.
	 *
	 * @param array<string,mixed> $payload Payload.
	 * @return string
	 */
	private function sign( array $payload ): string {
		$secret = (string) $this->settings->get( 'central_site_key', '' );
		if ( '' === $secret ) {
			$secret = wp_salt( 'auth' );
		}
		$body = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES );
		return hash_hmac( 'sha256', (string) $body . '|' . $payload['generated_at'] . '|' . $payload['nonce'], $secret );
	}
}
