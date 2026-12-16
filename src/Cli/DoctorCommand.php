<?php
/**
 * WP-CLI commands for Farovation WP Doctor.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Cli;

use Farovation\WpDoctor\Contracts\EventRepository;
use Farovation\WpDoctor\Contracts\MetricsRepository;
use Farovation\WpDoctor\Detection\ScanManager;
use Farovation\WpDoctor\Email\Notifier;
use Farovation\WpDoctor\Fixes\FixManager;
use Farovation\WpDoctor\Health\HealthScore;
use Farovation\WpDoctor\Integrations\CentralReporter;
use Farovation\WpDoctor\Security\Retention;
use Farovation\WpDoctor\Support\Settings;

defined( 'WP_CLI' ) || exit;

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	\WP_CLI::add_command( 'fwd', new DoctorCommand(
		null, null, null, null, null, null, null, null, null
	) );
}

/**
 * Wire-up holder so the command can be configured lazily by the plugin
 * container. The static $singleton set by Plugin.php allows full access.
 */
final class DoctorCommand {

	/**
	 * Scan manager.
	 *
	 * @var ScanManager|null
	 */
	private static $scanner;

	/**
	 * Fix manager.
	 *
	 * @var FixManager|null
	 */
	private static $fixer;

	/**
	 * Events.
	 *
	 * @var EventRepository|null
	 */
	private static $events;

	/**
	 * Metrics.
	 *
	 * @var MetricsRepository|null
	 */
	private static $metrics;

	/**
	 * Health.
	 *
	 * @var HealthScore|null
	 */
	private static $health;

	/**
	 * Notifier.
	 *
	 * @var Notifier|null
	 */
	private static $notifier;

	/**
	 * Retention.
	 *
	 * @var Retention|null
	 */
	private static $retention;

	/**
	 * Minimal constructor placeholder (services injected statically).
	 *
	 * @param mixed $scanner  Scanner.
	 * @param mixed $fixer    Fixer.
	 * @param mixed $events   Events.
	 * @param mixed $metrics  Metrics.
	 * @param mixed $health   Health.
	 * @param mixed $notifier Notifier.
	 * @param mixed $retention Retention.
	 * @param mixed $scanmgr  Unused.
	 * @param mixed $unused   Unused.
	 */
	public function __construct( $scanner = null, $fixer = null, $events = null, $metrics = null, $health = null, $notifier = null, $retention = null, $scanmgr = null, $unused = null ) {
		// Services are set via static setters from Plugin container.
	}

	/**
	 * Inject the running services (called by Plugin::register_cli()).
	 *
	 * @param ScanManager       $scanner  Scanner.
	 * @param FixManager        $fixer    Fixer.
	 * @param EventRepository   $events   Events.
	 * @param MetricsRepository $metrics  Metrics.
	 * @param HealthScore       $health   Health.
	 * @param Notifier          $notifier Notifier.
	 * @param Retention         $retention Retention.
	 * @return void
	 */
	public static function wire(
		ScanManager $scanner,
		FixManager $fixer,
		EventRepository $events,
		MetricsRepository $metrics,
		HealthScore $health,
		Notifier $notifier,
		Retention $retention
	): void {
		self::$scanner  = $scanner;
		self::$fixer    = $fixer;
		self::$events   = $events;
		self::$metrics  = $metrics;
		self::$health   = $health;
		self::$notifier = $notifier;
		self::$retention = $retention;
	}

	/**
	 * WP fwd status
	 *
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		$data = array(
			'plugin'       => defined( 'FAROVATION_WP_DOCTOR_VERSION' ) ? FAROVATION_WP_DOCTOR_VERSION : '1.0.0',
			'health_score' => self::$health ? self::$health->score() : null,
			'open_critical' => self::$events ? self::$events->count_open( 'critical' ) : null,
			'open_high'    => self::$events ? self::$events->count_open( 'high' ) : null,
			'open_total'   => self::$events ? self::$events->count_open() : null,
			'last_scan'    => get_option( 'fwd_last_scan', '' ),
			'last_email'   => get_option( 'fwd_last_email', '' ),
			'cron_disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'protected'    => (array) get_option( 'fwd_protected_paths', array() ),
		);
		$this->render( $data, $assoc_args );
	}

	/**
	 * Run WP fwd scan [--type=...]
	 *
	 * @param array<mixed> $args       Args.
	 * @param array<mixed> $assoc_args Assoc args.
	 * @return void
	 */
	public function scan( $args, $assoc_args ) {
		if ( ! self::$scanner ) {
			\WP_CLI::error( 'Farovation WP Doctor is not initialized. Check the plugin is active.' );
		}
		$type = isset( $assoc_args['type'] ) ? sanitize_key( (string) $assoc_args['type'] ) : '';
		$dry  = \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );

		\WP_CLI::log( 'Starting scan…' );

		$result = self::$scanner->run( '' !== $type ? $type : array(), true, (bool) $dry );

		update_option( 'fwd_last_scan', current_time( 'mysql' ), false );

		$this->render( array(
			'scanned'   => $result['scanned'],
			'persisted' => $result['persisted'],
			'total'     => $result['total'],
			'dry_run'   => (bool) $dry,
		), $assoc_args );

		\WP_CLI::success( 'Scan finished.' );
	}

	/**
	 * Generate WP fwd report [--format=json]
	 *
	 * @param array<mixed> $args       Args.
	 * @param array<mixed> $assoc_args Assoc args.
	 * @return void
	 */
	public function report( $args, $assoc_args ) {
		$data = array(
			'health_score' => self::$health ? self::$health->score() : null,
			'breakdown'    => self::$health ? self::$health->breakdown() : array(),
			'open_total'   => self::$events ? self::$events->count_open() : null,
			'last_scan'    => get_option( 'fwd_last_scan', '' ),
		);
		$this->render( $data, $assoc_args );
	}

	/**
	 * Send a signed report to the central install and print the HTTP result:
	 * WP fwd central-test [--format=json]
	 *
	 * @param array<mixed> $args       Args.
	 * @param array<mixed> $assoc_args Assoc args.
	 * @return void
	 */
	public function central_test( $args, $assoc_args ) {
		if ( ! self::$events || ! self::$metrics || ! self::$health ) {
			\WP_CLI::error( 'Farovation WP Doctor is not initialized. Check the plugin is active.' );
		}
		$reporter = new CentralReporter( new Settings(), self::$events, self::$metrics, self::$health );
		$result   = $reporter->report();

		$this->render( $result, $assoc_args );

		if ( ! empty( $result['ok'] ) ) {
			\WP_CLI::success( 'Central accepted the report (HTTP ' . (int) $result['http_code'] . ').' );
			return;
		}
		\WP_CLI::error( sprintf(
			'Central report failed: HTTP %1$d %2$s %3$s',
			(int) $result['http_code'],
			(string) $result['error'],
			(string) $result['body']
		) );
	}

	/**
	 * List events: WP fwd events list [--severity] [--status] [--format]
	 *
	 * @param array<mixed> $args       Args.
	 * @param array<mixed> $assoc_args Assoc args.
	 * @return void
	 */
	public function events( $args, $assoc_args ) {
		$sub = isset( $args[0] ) ? (string) $args[0] : 'list';

		if ( 'resolve' === $sub ) {
			$id = isset( $args[1] ) ? (int) $args[1] : 0;
			if ( $id <= 0 ) {
				\WP_CLI::error( 'Event id required: wp fwd events resolve <id>' );
			}
			if ( ! self::$events ) {
				\WP_CLI::error( 'Plugin not initialized.' );
			}
			self::$events->resolve( $id, 'Resolved via WP-CLI.' );
			\WP_CLI::success( sprintf( 'Event %d resolved.', $id ) );
			return;
		}

		if ( ! self::$events ) {
			\WP_CLI::error( 'Plugin not initialized.' );
		}

		$rows = self::$events->query( array(
			'severity' => isset( $assoc_args['severity'] ) ? sanitize_key( (string) $assoc_args['severity'] ) : '',
			'status'   => isset( $assoc_args['status'] ) ? sanitize_key( (string) $assoc_args['status'] ) : '',
			'limit'    => isset( $assoc_args['limit'] ) ? (int) $assoc_args['limit'] : 50,
		) );

		// Event table format.
		$table = array();
		foreach ( $rows as $row ) {
			$table[] = array(
				'ID'       => (int) $row->id,
				'Severity' => (string) $row->severity,
				'Type'     => (string) $row->event_type,
				'Status'   => (string) $row->status,
				'Hits'     => (int) $row->occurrence_count,
				'Title'    => (string) $row->title,
				'Last'     => (string) $row->last_seen_at,
			);
		}

		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		if ( 'json' === $format ) {
			\WP_CLI::log( wp_json_encode( $table ) );
		} else {
			\WP_CLI\Utils\format_items( 'table', $table, array( 'ID', 'Severity', 'Type', 'Status', 'Hits', 'Title', 'Last' ) );
		}
	}

	/**
	 * Apply WP fwd fix <id> [--dry-run|--apply]
	 *
	 * @param array<mixed> $args       Args.
	 * @param array<mixed> $assoc_args Assoc args.
	 * @return void
	 */
	public function fix( $args, $assoc_args ) {
		$id  = isset( $args[0] ) ? (int) $args[0] : 0;
		if ( $id <= 0 ) {
			\WP_CLI::error( 'Event id required: wp fwd fix <id>' );
		}

		$event = self::$events->find( $id );
		if ( ! $event ) {
			\WP_CLI::error( 'Event not found.' );
		}

		$rec   = json_decode( (string) $event->recommendation_json, true );
		$fixid = is_array( $rec ) && ! empty( $rec['fix'] ) ? (string) $rec['fix'] : '';

		if ( '' === $fixid || ! self::$fixer->get( $fixid ) ) {
			\WP_CLI::warning( 'This event has no safe auto-fix available. Only recommended changes are permitted.' );
			\WP_CLI\Utils\format_items( 'table', array( array( 'Event' => $id, 'Recommended action' => (string) ( is_array( $rec ) ? ( $rec['action'] ?? '-' ) : '-' ) ) ), array( 'Event', 'Recommended action' ) );
			return;
		}

		if ( isset( $assoc_args['dry-run'] ) ) {
			$result = self::$fixer->dry_run( $fixid, $id );
			$this->render_result( $result );
			return;
		}

		if ( isset( $assoc_args['apply'] ) ) {
			$result = self::$fixer->apply( $fixid, $id );
			$this->render_result( $result );
			return;
		}

		\WP_CLI::warning( 'Specify --dry-run or --apply. Nothing changed.' );
	}

	/**
	 * Rollback WP fwd change <change-id> [--reason]
	 *
	 * @param array<mixed> $args       Args.
	 * @param array<mixed> $assoc_args Assoc args.
	 * @return void
	 */
	public function rollback( $args, $assoc_args ) {
		$id = isset( $args[0] ) ? (int) $args[0] : 0;
		if ( $id <= 0 ) {
			\WP_CLI::error( 'Change id required: wp fwd rollback <change-id>' );
		}
		$result = self::$fixer->rollback( $id, (string) ( $assoc_args['reason'] ?? '' ) );
		$this->render_result( $result );
	}

	/**
	 * Send WP fwd mail test
	 *
	 * @param array<mixed> $args       Args.
	 * @param array<mixed> $assoc_args Assoc args.
	 * @return void
	 */
	public function mail( $args, $assoc_args ) {
		$sub = isset( $args[0] ) ? (string) $args[0] : 'test';
		if ( 'test' !== $sub ) {
			\WP_CLI::error( 'Sub-command must be "test".' );
		}
		$sent = self::$notifier->send_test();
		if ( $sent ) {
			update_option( 'fwd_last_email', current_time( 'mysql' ), false );
			\WP_CLI::success( 'Test email sent.' );
		} else {
			\WP_CLI::error( 'Test email could not be sent. Check the site mail settings (SMTP).' );
		}
	}

	/**
	 * Run WP fwd cleanup
	 *
	 * @param array<mixed> $args       Args.
	 * @param array<mixed> $assoc_args Assoc args.
	 * @return void
	 */
	public function cleanup( $args, $assoc_args ) {
		$removed = self::$retention->cleanup();
		$this->render( $removed, $assoc_args );
		\WP_CLI::success( 'Cleanup finished.' );
	}

	/**
	 * Render a key/value result in table or JSON format.
	 *
	 * @param array<string,mixed> $data       Data.
	 * @param array<mixed>        $assoc_args Assoc args.
	 * @return void
	 */
	private function render( array $data, array $assoc_args ): void {
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		if ( 'json' === $format ) {
			\WP_CLI::log( wp_json_encode( $data ) );
			return;
		}
		$rows = array();
		foreach ( $data as $key => $value ) {
			$rows[] = array( 'Key' => $key, 'Value' => is_scalar( $value ) ? (string) $value : wp_json_encode( $value ) );
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'Key', 'Value' ) );
	}

	/**
	 * Render a FixResult.
	 *
	 * @param \Farovation\WpDoctor\Fixes\FixResult $result Result.
	 * @return void
	 */
	private function render_result( $result ): void {
		if ( $result->is_success() ) {
			\WP_CLI::success( $result->message() );
		} else {
			\WP_CLI::warning( $result->message() );
		}
	}
}
