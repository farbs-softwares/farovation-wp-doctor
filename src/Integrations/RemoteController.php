<?php
/**
 * Remote-control REST endpoints for the central dashboard.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Integrations;

use Farovation\WpDoctor\Fixes\FixManager;
use Farovation\WpDoctor\Security\Capabilities;
use Farovation\WpDoctor\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Allows the (trusted) central dashboard to request a scan or apply/rollback
 * a fix on this site. Auth is HMAC-SHA256 over the request using the shared
 * site key; remote actions are OFF unless the setting is enabled, and fixes
 * always pass through backup + rollback recording.
 */
final class RemoteController {

	const NAMESPACE = 'fwd/v1/remote';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Shared site key (same as central_site_key).
	 *
	 * @var string
	 */
	private $site_key;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings  = $settings;
		$this->site_key  = (string) $settings->get( 'central_site_key', '' );
	}

	/**
	 * Register routes.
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
			'/scan',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'scan' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/fix/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'fix' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/rollback/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rollback' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
	}

	/**
	 * HMAC auth + remote-actions gate.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function permission( $request ) {
		if ( ! $this->settings->get( 'central_enabled', false ) ) {
			return new \WP_Error( 'remote_disabled', __( 'Central reporting is disabled.', 'farovation-wp-doctor' ), array( 'status' => 403 ) );
		}
		if ( ! $this->settings->get( 'central_remote_actions', false ) ) {
			return new \WP_Error( 'remote_actions_disabled', __( 'Remote actions are disabled on this site.', 'farovation-wp-doctor' ), array( 'status' => 403 ) );
		}
		if ( '' === $this->site_key ) {
			return new \WP_Error( 'remote_no_key', __( 'Central site key is not configured.', 'farovation-wp-doctor' ), array( 'status' => 403 ) );
		}

		$ts   = (string) $request->get_header( 'X-FWD-Timestamp' );
		$nonce = (string) $request->get_header( 'X-FWD-Nonce' );
		$sig   = (string) $request->get_header( 'X-FWD-Signature' );

		if ( '' === $ts || '' === $nonce || '' === $sig ) {
			return new \WP_Error( 'remote_bad_headers', __( 'Missing auth headers.', 'farovation-wp-doctor' ), array( 'status' => 401 ) );
		}

		// Timestamp window (5 minutes).
		if ( abs( (int) $ts - time() ) > 300 ) {
			return new \WP_Error( 'remote_stale', __( 'Request timestamp is outside the allowed window.', 'farovation-wp-doctor' ), array( 'status' => 401 ) );
		}

		// Replay guard: record the nonce only after the signature check so an
		// unsigned flood of garbage requests cannot burn legitimate nonces.
		$replay_key = 'fwd_rr_' . md5( $nonce );
		if ( get_transient( $replay_key ) ) {
			return new \WP_Error( 'remote_replay', __( 'Request nonce was already used.', 'farovation-wp-doctor' ), array( 'status' => 401 ) );
		}

		// Re-build the canonical string exactly like the central sender.
		$route = '/' . ltrim( (string) $request->get_route(), '/' );
		$expected = hash_hmac( 'sha256', $route . '|' . $ts . '|' . $nonce, $this->site_key );

		if ( ! hash_equals( $expected, $sig ) ) {
			return new \WP_Error( 'remote_bad_signature', __( 'Invalid signature.', 'farovation-wp-doctor' ), array( 'status' => 401 ) );
		}

		set_transient( $replay_key, 1, 10 * MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * GET status.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function status( $request ) {
		$events = new \Farovation\WpDoctor\Database\EventRepository();
		return rest_ensure_response( array(
			'status' => 'ok',
			'version' => defined( 'FAROVATION_WP_DOCTOR_VERSION' ) ? FAROVATION_WP_DOCTOR_VERSION : '1.0.2',
		) );
	}

	/**
	 * POST scan.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function scan( $request ) {
		$scanner = $this->get_scanner();
		$result  = $scanner->run( array(), false );
		update_option( 'fwd_last_scan', current_time( 'mysql' ), false );
		$this->report_central();

		return rest_ensure_response( array(
			'scanned'   => $result['scanned'],
			'persisted' => $result['persisted'],
			'total'     => $result['total'],
		) );
	}

	/**
	 * POST fix/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function fix( $request ) {
		$events = new \Farovation\WpDoctor\Database\EventRepository();
		$event  = $events->find( (int) $request['id'] );
		if ( ! $event ) {
			return new \WP_Error( 'not_found', __( 'Event not found.', 'farovation-wp-doctor' ), array( 'status' => 404 ) );
		}

		// The central admin already confirmed in the dashboard; apply with full
		// backup + rollback recording, bypassing the local mode gate only for
		// this explicit, authenticated remote request.
		$rec    = json_decode( (string) $event->recommendation_json, true );
		$fix_id = is_array( $rec ) && ! empty( $rec['fix'] ) ? (string) $rec['fix'] : '';
		if ( '' === $fix_id || ! $this->get_fixer()->get( $fix_id ) ) {
			return new \WP_Error( 'no_fix', __( 'No fixer available for this event.', 'farovation-wp-doctor' ), array( 'status' => 422 ) );
		}

		$extra = is_array( $rec ) && isset( $rec['path_prefix'] ) ? array( 'path_prefix' => (string) $rec['path_prefix'] ) : array();
		$result = $this->get_fixer()->apply( $fix_id, (int) $event->id, $extra + array( '_central_approved' => true ) );

		if ( $result->is_success() ) {
			$this->report_central();
		}

		return rest_ensure_response( array(
			'status'  => $result->status(),
			'message' => $result->message(),
			'details' => $result->details(),
		) );
	}

	/**
	 * POST rollback/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function rollback( $request ) {
		$result = $this->get_fixer()->rollback( (int) $request['id'] );
		if ( $result->is_success() ) {
			$this->report_central();
		}
		return rest_ensure_response( array(
			'status'  => $result->status(),
			'message' => $result->message(),
		) );
	}

	/**
	 * Push a fresh signed report to the central dashboard (after state changes).
	 *
	 * @return void
	 */
	private function report_central(): void {
		$events  = new \Farovation\WpDoctor\Database\EventRepository();
		$metrics = new \Farovation\WpDoctor\Database\MetricsRepository();
		$health  = new \Farovation\WpDoctor\Health\HealthScore( $events );
		$central = new CentralReporter( $this->settings, $events, $metrics, $health );
		if ( $central->enabled() ) {
			$central->report();
		}
	}

	/**
	 * Build the scanner on demand.
	 *
	 * Prefers the shared container so remote scans behave exactly like cron
	 * scans; falls back to a local build when the container is not booted.
	 *
	 * @return \Farovation\WpDoctor\Detection\ScanManager
	 */
	private function get_scanner() {
		$shared = \Farovation\WpDoctor\Plugin::instance()->get( 'scanner' );
		if ( $shared instanceof \Farovation\WpDoctor\Detection\ScanManager ) {
			return $shared;
		}

		$events = new \Farovation\WpDoctor\Database\EventRepository();
		$metrics = new \Farovation\WpDoctor\Database\MetricsRepository();
		$changes = new \Farovation\WpDoctor\Database\ChangeRepository();
		$jobs    = new \Farovation\WpDoctor\Database\JobRepository();
		$scanner = new \Farovation\WpDoctor\Detection\ScanManager( $this->settings, $events, $metrics, $changes, $jobs );
		$scanner->register( new \Farovation\WpDoctor\Detection\HealthScanner() );
		$scanner->register( new \Farovation\WpDoctor\Detection\SecurityScanner() );
		$scanner->register( new \Farovation\WpDoctor\Detection\WooCommerceScanner() );
		$scanner->register( new \Farovation\WpDoctor\Detection\PerformanceScanner() );
		$scanner->register( new \Farovation\WpDoctor\Detection\CrawlScanner() );
		$scanner->register( new \Farovation\WpDoctor\Detection\ServiceScanner() );
		$scanner->register( new \Farovation\WpDoctor\Detection\OpCacheScanner() );
		$scanner->register( new \Farovation\WpDoctor\Detection\CronScanner() );
		$scanner->register( new \Farovation\WpDoctor\Detection\ErrorsScanner() );
		$scanner->register( new \Farovation\WpDoctor\Detection\HtaccessScanner() );
		return $scanner;
	}

	/**
	 * Build the fixer on demand (shared container first, local fallback).
	 *
	 * @return FixManager
	 */
	private function get_fixer() {
		$shared = \Farovation\WpDoctor\Plugin::instance()->get( 'fixer' );
		if ( $shared instanceof FixManager ) {
			return $shared;
		}

		$events  = new \Farovation\WpDoctor\Database\EventRepository();
		$changes = new \Farovation\WpDoctor\Database\ChangeRepository();
		$fixer   = new FixManager( $this->settings, $changes, $events, new \Farovation\WpDoctor\Fixes\BackupManager() );
		$fixer->register( new \Farovation\WpDoctor\Fixes\CleanExpiredTransientsFix() );
		$fixer->register( new \Farovation\WpDoctor\Fixes\FilePermissionsFix() );
		$fixer->register( new \Farovation\WpDoctor\Fixes\BotRateLimitFix() );
		$fixer->register( new \Farovation\WpDoctor\Fixes\DisableXmlRpcFix() );
		$fixer->register( new \Farovation\WpDoctor\Fixes\AddRealCronFix() );
		$fixer->register( new \Farovation\WpDoctor\Fixes\CacheControlFix() );
		$fixer->register( new \Farovation\WpDoctor\Fixes\UndefinedFunctionFix() );
		$fixer->register( new \Farovation\WpDoctor\Fixes\PhpFpmSettingsFix() );
		return $fixer;
	}
}
