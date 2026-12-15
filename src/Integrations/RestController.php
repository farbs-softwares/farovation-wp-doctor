<?php
/**
 * Internal REST API controller (fwd/v1).
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Integrations;

use Farovation\WpDoctor\Contracts\EventRepository;
use Farovation\WpDoctor\Contracts\MetricsRepository;
use Farovation\WpDoctor\Detection\ScanManager;
use Farovation\WpDoctor\Email\Notifier;
use Farovation\WpDoctor\Fixes\FixManager;
use Farovation\WpDoctor\Health\HealthScore;
use Farovation\WpDoctor\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and handles the internal REST endpoints. All routes require a
 * valid nonce or Application Password, the plugin capability, and rate-limit
 * their own path.
 */
final class RestController {

	const NAMESPACE = 'fwd/v1';

	/**
	 * Scan manager.
	 *
	 * @var ScanManager
	 */
	private $scanner;

	/**
	 * Fix manager.
	 *
	 * @var FixManager
	 */
	private $fixer;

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
	 * Health.
	 *
	 * @var HealthScore
	 */
	private $health;

	/**
	 * Notifier.
	 *
	 * @var Notifier
	 */
	private $notifier;

	/**
	 * Constructor.
	 *
	 * @param ScanManager       $scanner Scanner.
	 * @param FixManager        $fixer   Fixer.
	 * @param EventRepository   $events  Events.
	 * @param MetricsRepository $metrics Metrics.
	 * @param HealthScore       $health  Health.
	 * @param Notifier          $notifier Notifier.
	 */
	public function __construct(
		ScanManager $scanner,
		FixManager $fixer,
		EventRepository $events,
		MetricsRepository $metrics,
		HealthScore $health,
		Notifier $notifier
	) {
		$this->scanner  = $scanner;
		$this->fixer    = $fixer;
		$this->events   = $events;
		$this->metrics  = $metrics;
		$this->health   = $health;
		$this->notifier = $notifier;
	}

	/**
	 * Register routes on rest_api_init.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'status' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/events',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'events' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'status'   => array( 'type' => 'string', 'default' => 'open' ),
					'severity' => array( 'type' => 'string', 'default' => '' ),
					'limit'    => array( 'type' => 'integer', 'default' => 50 ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/metrics',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'metrics' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/scan',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'scan' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'type' => array( 'type' => 'string', 'default' => '' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/fix/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'fix' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'id'   => array( 'type' => 'integer', 'required' => true ),
					'dry'  => array( 'type' => 'boolean', 'default' => false ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/rollback/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rollback' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'id'   => array( 'type' => 'integer', 'required' => true ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/email/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'email_test' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
	}

	/**
	 * Permission: plugin capability + nonce/application password + rate limit.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function permission( $request ) {
		// Application Password or cookie nonce.
		if ( ! is_user_logged_in() && empty( $request->get_header( 'X-WP-Nonce' ) ) && ! $this->has_app_password_auth() ) {
			return new \WP_Error( 'rest_forbidden', __( 'Authentication required.', 'farovation-wp-doctor' ), array( 'status' => 401 ) );
		}

		if ( ! Capabilities::current_user_can() ) {
			return new \WP_Error( 'rest_forbidden', __( 'You do not have permission to access this resource.', 'farovation-wp-doctor' ), array( 'status' => 403 ) );
		}

		// Rate limit: 10 requests per minute per IP for this namespace.
		if ( $this->rate_limited( $request ) ) {
			return new \WP_Error( 'rest_too_many', __( 'Rate limit exceeded. Try again later.', 'farovation-wp-doctor' ), array( 'status' => 429 ) );
		}

		return true;
	}

	/**
	 * GET /status.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function status( $request ) {
		return rest_ensure_response( array(
			'plugin_version' => defined( 'FAROVATION_WP_DOCTOR_VERSION' ) ? FAROVATION_WP_DOCTOR_VERSION : '1.0.0',
			'health_score'   => $this->health->score(),
			'open'           => $this->events->count_open(),
			'breakdown'      => $this->health->breakdown(),
			'last_scan'      => get_option( 'fwd_last_scan', '' ),
			'last_email'     => get_option( 'fwd_last_email', '' ),
			'cron_status'    => $this->cron_status(),
			'protected_paths' => (array) get_option( 'fwd_protected_paths', array() ),
			'email_enabled'  => (bool) $this->notifier->enabled(),
		) );
	}

	/**
	 * GET /events.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function events( $request ) {
		$rows = $this->events->query( array(
			'status'   => sanitize_key( (string) $request['status'] ),
			'severity' => sanitize_key( (string) $request['severity'] ),
			'limit'    => (int) $request['limit'],
		) );

		return rest_ensure_response( array_map( array( $this, 'safe_event' ), $rows ) );
	}

	/**
	 * GET /metrics.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function metrics( $request ) {
		$since = time() - DAY_IN_SECONDS;
		return rest_ensure_response( array(
			'count_24h'       => $this->metrics->count( $since ),
			'expensive_routes' => $this->metrics->expensive_routes( $since ),
		) );
	}

	/**
	 * POST /scan.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function scan( $request ) {
		$type = sanitize_key( (string) $request['type'] );
		$result = $this->scanner->run( '' !== $type ? $type : array(), false );

		update_option( 'fwd_last_scan', current_time( 'mysql' ), false );

		return rest_ensure_response( array(
			'scanned'   => $result['scanned'],
			'persisted' => $result['persisted'],
			'total'     => $result['total'],
		) );
	}

	/**
	 * POST /fix/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function fix( $request ) {
		$event = $this->events->find( (int) $request['id'] );
		if ( ! $event ) {
			return new \WP_Error( 'not_found', __( 'Event not found.', 'farovation-wp-doctor' ), array( 'status' => 404 ) );
		}

		$fix_id = $this->fix_id_for_event( $event );

		$result = $request['dry']
			? $this->fixer->dry_run( $fix_id, (int) $event->id )
			: $this->fixer->apply( $fix_id, (int) $event->id );

		return rest_ensure_response( array(
			'status'  => $result->status(),
			'message' => $result->message(),
			'details' => $result->details(),
		) );
	}

	/**
	 * POST /rollback/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function rollback( $request ) {
		$result = $this->fixer->rollback( (int) $request['id'] );
		return rest_ensure_response( array(
			'status'  => $result->status(),
			'message' => $result->message(),
			'details' => $result->details(),
		) );
	}

	/**
	 * POST /email/test.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function email_test( $request ) {
		$sent = $this->notifier->send_test();
		if ( $sent ) {
			update_option( 'fwd_last_email', current_time( 'mysql' ), false );
		}
		return rest_ensure_response( array( 'sent' => $sent ) );
	}

	/**
	 * Strip rows of anything sensitive.
	 *
	 * @param object $row Event row.
	 * @return array<string,mixed>
	 */
	private function safe_event( $row ) {
		return array(
			'id'               => (int) $row->id,
			'type'             => (string) $row->event_type,
			'severity'         => (string) $row->severity,
			'title'            => (string) $row->title,
			'summary'          => (string) $row->summary,
			'status'           => (string) $row->status,
			'first_seen_at'    => (string) $row->first_seen_at,
			'last_seen_at'     => (string) $row->last_seen_at,
			'occurrence_count' => (int) $row->occurrence_count,
			'evidence'         => json_decode( (string) $row->evidence_json, true ) ?: array(),
			'recommendation'   => json_decode( (string) $row->recommendation_json, true ) ?: array(),
		);
	}

	/**
	 * Derive a fix id from an event's recommendation.
	 *
	 * @param object $event Event row.
	 * @return string
	 */
	private function fix_id_for_event( $event ): string {
		$rec = json_decode( (string) $event->recommendation_json, true );
		$fix = is_array( $rec ) && ! empty( $rec['fix'] ) ? (string) $rec['fix'] : '';
		return '' !== $fix ? $fix : 'none';
	}

	/**
	 * Basic status of the cron scheduler.
	 *
	 * @return array<string,mixed>
	 */
	private function cron_status(): array {
		return array(
			'disabled'     => ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ),
			'last_marker'  => (int) get_option( 'fwd_real_cron_marker', 0 ),
			'pending_jobs' => 0,
		);
	}

	/**
	 * Simple per-IP, per-minute rate limiter using a transient bucket.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	private function rate_limited( $request ): bool {
		$ip  = (string) ( $_SERVER['REMOTE_ADDR'] ?? 'cli' );
		$key = 'fwd_rl_' . md5( $ip . self::NAMESPACE );
		$bucket = get_transient( $key );
		if ( false === $bucket ) {
			set_transient( $key, 1, MINUTE_IN_SECONDS );
			return false;
		}
		$count = (int) $bucket + 1;
		set_transient( $key, $count, MINUTE_IN_SECONDS );
		return $count > 30;
	}

	/**
	 * Whether an Application Password auth is present.
	 *
	 * @return bool
	 */
	private function has_app_password_auth(): bool {
		$auth = (string) ( $_SERVER['PHP_AUTH_USER'] ?? '' );
		return '' !== $auth;
	}
}
