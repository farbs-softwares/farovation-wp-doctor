<?php
/**
 * Main plugin container: wires services, cron, REST, CLI, admin and fixes.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor;

use Farovation\WpDoctor\Admin\Menu;
use Farovation\WpDoctor\Cli\DoctorCommand;
use Farovation\WpDoctor\Database\ChangeRepository;
use Farovation\WpDoctor\Database\EventRepository;
use Farovation\WpDoctor\Database\JobRepository;
use Farovation\WpDoctor\Database\MetricsRepository;
use Farovation\WpDoctor\Database\Schema;
use Farovation\WpDoctor\Detection\CrawlScanner;
use Farovation\WpDoctor\Detection\CronScanner;
use Farovation\WpDoctor\Detection\ErrorsScanner;
use Farovation\WpDoctor\Detection\HealthScanner;
use Farovation\WpDoctor\Detection\HtaccessScanner;
use Farovation\WpDoctor\Detection\OpCacheScanner;
use Farovation\WpDoctor\Detection\PerformanceScanner;
use Farovation\WpDoctor\Detection\ScanManager;
use Farovation\WpDoctor\Detection\SecurityScanner;
use Farovation\WpDoctor\Detection\ServiceScanner;
use Farovation\WpDoctor\Detection\WooCommerceScanner;
use Farovation\WpDoctor\Email\DailyReport;
use Farovation\WpDoctor\Email\EmailState;
use Farovation\WpDoctor\Email\Notifier;
use Farovation\WpDoctor\Email\Renderer;
use Farovation\WpDoctor\Fixes\AddRealCronFix;
use Farovation\WpDoctor\Fixes\BackupManager;
use Farovation\WpDoctor\Fixes\BotRateLimitFix;
use Farovation\WpDoctor\Fixes\CacheControlFix;
use Farovation\WpDoctor\Fixes\CleanExpiredTransientsFix;
use Farovation\WpDoctor\Fixes\DisableXmlRpcFix;
use Farovation\WpDoctor\Fixes\FilePermissionsFix;
use Farovation\WpDoctor\Fixes\FixManager;
use Farovation\WpDoctor\Fixes\PhpFpmSettingsFix;
use Farovation\WpDoctor\Fixes\UndefinedFunctionFix;
use Farovation\WpDoctor\Health\HealthScore;
use Farovation\WpDoctor\Integrations\CentralReporter;
use Farovation\WpDoctor\Integrations\RestController;
use Farovation\WpDoctor\Logging\Logger;
use Farovation\WpDoctor\Metrics\RequestMonitor;
use Farovation\WpDoctor\Security\Retention;
use Farovation\WpDoctor\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Composition root. `Plugin::instance()->run()` boots everything.
 */
final class Plugin {

	const SCHEDULE_SCAN    = 'fwd_hourly_scan';
	const SCHEDULE_CLEANUP = 'fwd_daily_cleanup';
	const SCHEDULE_REPORT  = 'fwd_daily_report';

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Services.
	 *
	 * @var array<string,mixed>
	 */
	private $services = array();

	/**
	 * Singleton accessor.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Prevent direct instantiation.
	 */
	private function __construct() {
	}

	/**
	 * Build the container and register hooks.
	 *
	 * @return void
	 */
	public function run(): void {
		$this->boot_services();
		$this->register_runtime_hooks();
		$this->register_cron();
		$this->register_rest();
		$this->register_cli();
		$this->register_admin();
		$this->register_firewall();
	}

	/**
	 * Activation: schema + defaults + cron.
	 *
	 * @return void
	 */
	public function activation(): void {
		$schema = new Schema();
		$schema->install();

		// Defaults.
		update_option( 'fwd_settings', Settings::defaults(), false );
		update_option( 'fwd_db_version', Schema::VERSION, false );

		// Generate a stable site id.
		if ( ! get_option( 'fwd_site_id' ) ) {
			update_option( 'fwd_site_id', md5( (string) home_url() ), false );
		}

		$this->register_cron();
		wp_clear_scheduled_hook( self::SCHEDULE_SCAN );
		wp_schedule_event( time() + 10, 'hourly', self::SCHEDULE_SCAN );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::SCHEDULE_CLEANUP );
		wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', self::SCHEDULE_REPORT );
	}

	/**
	 * Deactivation: remove our cron schedules (keep data/logs).
	 *
	 * @return void
	 */
	public function deactivation(): void {
		wp_clear_scheduled_hook( self::SCHEDULE_SCAN );
		wp_clear_scheduled_hook( self::SCHEDULE_CLEANUP );
		wp_clear_scheduled_hook( self::SCHEDULE_REPORT );
	}

	/**
	 * Build core service instances.
	 *
	 * @return void
	 */
	private function boot_services(): void {
		$settings = new Settings();

		$events   = new EventRepository();
		$metrics  = new MetricsRepository();
		$changes  = new ChangeRepository();
		$jobs     = new JobRepository();

		$health   = new HealthScore( $events );

		$scanner = new ScanManager( $settings, $events, $metrics, $changes, $jobs );
		$scanner->register( new HealthScanner() );
		$scanner->register( new SecurityScanner() );
		$scanner->register( new WooCommerceScanner() );
		$scanner->register( new PerformanceScanner() );
		$scanner->register( new CrawlScanner() );
		$scanner->register( new ServiceScanner() );
		$scanner->register( new OpCacheScanner() );
		$scanner->register( new CronScanner() );
		$scanner->register( new ErrorsScanner() );
		$scanner->register( new HtaccessScanner() );

		$notifier = new Notifier( $settings, new EmailState(), new Renderer() );

		$backup   = new BackupManager();
		$fixer    = new FixManager( $settings, $changes, $events, $backup );
		$fixer->register( new CleanExpiredTransientsFix() );
		$fixer->register( new FilePermissionsFix() );
		$fixer->register( new BotRateLimitFix() );
		$fixer->register( new DisableXmlRpcFix() );
		$fixer->register( new AddRealCronFix() );
		$fixer->register( new CacheControlFix() );
		$fixer->register( new UndefinedFunctionFix() );
		$fixer->register( new PhpFpmSettingsFix() );

		$retention = new Retention( $metrics, $events, $jobs, $settings );
		$report    = new DailyReport( $settings, $events, $metrics, $health );
		$central   = new CentralReporter( $settings, $events, $metrics, $health );

		$this->services = compact(
			'settings', 'events', 'metrics', 'changes', 'jobs', 'health',
			'scanner', 'notifier', 'backup', 'fixer', 'retention', 'report',
			'central'
		);
	}

	/**
	 * Register request monitoring + XML-RPC hook + mail hooks.
	 *
	 * @return void
	 */
	private function register_runtime_hooks(): void {
		$settings = $this->get( 'settings' );

		// Request metric collection (low overhead).
		$monitor = new RequestMonitor( $settings );
		$monitor->start();

		// XML-RPC disable filter from the fixer state.
		if ( get_option( 'fwd_disable_xmlrpc', 0 ) ) {
			add_filter(
				'xmlrpc_enabled',
				static function () {
					return false;
				}
			);
		}

		// Admin POST handlers (fixes page rollback).
		add_action( 'admin_post_fwd_rollback', array( $this, 'handle_rollback_post' ) );
		add_action( 'admin_post_fwd_fix', array( $this, 'handle_fix_post' ) );
		add_action( 'admin_post_fwd_dryrun', array( $this, 'handle_dryrun_post' ) );
		add_action( 'admin_post_fwd_rescan', array( $this, 'handle_rescan_post' ) );

		// Protection from a plain-text-error on plugin bootstrap if tables missing.
		add_action( 'init', array( $this, 'maybe_install_tables' ) );
	}

	/**
	 * Reinstall tables if they vanished (e.g. manual import). Cheap guard.
	 *
	 * @return void
	 */
	public function maybe_install_tables(): void {
		$version = get_option( 'fwd_db_version', '' );
		if ( Schema::VERSION !== $version ) {
			( new Schema() )->install();
		}
	}

	/**
	 * Register cron schedules + handlers.
	 *
	 * @return void
	 */
	private function register_cron(): void {
		add_filter(
			'cron_schedules',
			static function ( $schedules ) {
				$schedules['fwd_15min'] = array(
					'interval' => 15 * MINUTE_IN_SECONDS,
					'display'  => __( 'Farovation WP Doctor: 15 minutes', 'farovation-wp-doctor' ),
				);
				$schedules['fwd_hourly'] = array(
					'interval' => HOUR_IN_SECONDS,
					'display'  => __( 'Farovation WP Doctor: hourly', 'farovation-wp-doctor' ),
				);
				return $schedules;
			}
		);

		add_action( self::SCHEDULE_SCAN, array( $this, 'cron_scan' ) );
		add_action( self::SCHEDULE_CLEANUP, array( $this, 'cron_cleanup' ) );
		add_action( self::SCHEDULE_REPORT, array( $this, 'cron_report' ) );
	}

	/**
	 * Hourly scan + immediate alerts for new critical/high events.
	 *
	 * @return void
	 */
	public function cron_scan(): void {
		if ( wp_doing_cron() && ! $this->acquire_lock( 'scan' ) ) {
			return;
		}

		try {
			$result = $this->get( 'scanner' )->run( array(), false );

			// Find newly detected critical/high events and alert.
			$events = $this->get( 'events' );
			$open   = $events->query( array( 'status' => 'open', 'limit' => 50 ) );
			$notifier = $this->get( 'notifier' );

			foreach ( $open as $event ) {
				if ( ! in_array( (string) $event->severity, array( 'critical', 'high' ), true ) ) {
					continue;
				}
				$rec = json_decode( (string) $event->recommendation_json, true );
				$notifier->notify_event( array(
					'severity'    => (string) $event->severity,
					'fingerprint' => (string) $event->fingerprint,
					'title'       => (string) $event->title,
					'summary'     => (string) $event->summary,
					'evidence'    => json_decode( (string) $event->evidence_json, true ) ?: array(),
					'recommendation' => is_array( $rec ) ? $rec : array(),
				) );
			}

			// Report to central if configured.
			if ( $this->get( 'central' )->enabled() ) {
				$this->get( 'central' )->report();
			}
		} catch ( \Throwable $e ) {
			Logger::error( 'Cron scan failed', array( 'error' => $e->getMessage() ) );
		} finally {
			$this->release_lock( 'scan' );
		}
	}

	/**
	 * Daily retention + pre-dawn log rotation.
	 *
	 * @return void
	 */
	public function cron_cleanup(): void {
		if ( wp_doing_cron() && ! $this->acquire_lock( 'cleanup' ) ) {
			return;
		}
		try {
			$this->get( 'retention' )->cleanup();
		} catch ( \Throwable $e ) {
			Logger::error( 'Cleanup cron failed', array( 'error' => $e->getMessage() ) );
		} finally {
			$this->release_lock( 'cleanup' );
		}
	}

	/**
	 * Daily email report.
	 *
	 * The daily cron fires once per day at a fixed slot, so a narrow
	 * time-window gate would silently miss the configured send time. Instead
	 * the report is sent on the first run of the day (tracked by date) and
	 * the schedule is re-pointed at the configured time whenever it changes
	 * (see reschedule_daily_report()).
	 *
	 * @return void
	 */
	public function cron_report(): void {
		$settings = $this->get( 'settings' );
		if ( ! $settings->get( 'email_daily_report', true ) ) {
			return;
		}

		$today = current_time( 'Y-m-d' );
		if ( (string) get_option( 'fwd_last_report_date', '' ) === $today ) {
			return; // Already sent today.
		}

		if ( ! $this->acquire_lock( 'report' ) ) {
			return;
		}
		try {
			$sent = $this->get( 'notifier' )->send_daily( $this->get( 'report' )->sections() );
			if ( $sent ) {
				update_option( 'fwd_last_email', current_time( 'mysql' ), false );
				update_option( 'fwd_last_report_date', $today, false );
			}
		} catch ( \Throwable $e ) {
			Logger::error( 'Daily report failed', array( 'error' => $e->getMessage() ) );
		} finally {
			$this->release_lock( 'report' );
		}
	}

	/**
	 * Point the daily report cron at the configured site-local send time.
	 *
	 * @param string $time HH:MM in site-local time.
	 * @return void
	 */
	public function reschedule_daily_report( string $time ): void {
		$parts          = explode( ':', $time );
		$target_minutes = (int) ( $parts[0] ?? 7 ) * 60 + (int) ( $parts[1] ?? 0 );
		$now_minutes    = (int) current_time( 'G' ) * 60 + (int) current_time( 'i' );

		$delta = $target_minutes - $now_minutes;
		if ( $delta < 0 ) {
			$delta += DAY_IN_SECONDS / MINUTE_IN_SECONDS; // Tomorrow.
		}

		wp_clear_scheduled_hook( self::SCHEDULE_REPORT );
		wp_schedule_event( time() + $delta * MINUTE_IN_SECONDS, 'daily', self::SCHEDULE_REPORT );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	private function register_rest(): void {
		add_action( 'rest_api_init', array( $this, 'init_rest_routes' ) );
	}

	/**
	 * REST route init.
	 *
	 * @return void
	 */
	public function init_rest_routes(): void {
		$controller = new RestController(
			$this->get( 'scanner' ),
			$this->get( 'fixer' ),
			$this->get( 'events' ),
			$this->get( 'metrics' ),
			$this->get( 'health' ),
			$this->get( 'notifier' )
		);
		$controller->register_routes();

		// Remote-control endpoints used by a central dashboard.
		$remote = new \Farovation\WpDoctor\Integrations\RemoteController( $this->get( 'settings' ) );
		$remote->register_routes();
	}

	/**
	 * Register WP-CLI commands.
	 *
	 * @return void
	 */
	private function register_cli(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}
		DoctorCommand::wire(
			$this->get( 'scanner' ),
			$this->get( 'fixer' ),
			$this->get( 'events' ),
			$this->get( 'metrics' ),
			$this->get( 'health' ),
			$this->get( 'notifier' ),
			$this->get( 'retention' )
		);
	}

	/**
	 * Register the admin menu and pages.
	 *
	 * @return void
	 */
	private function register_admin(): void {
		if ( ! is_admin() ) {
			return;
		}
		$menu = new Menu(
			$this->get( 'events' ),
			$this->get( 'metrics' ),
			$this->get( 'changes' ),
			$this->get( 'health' ),
			$this->get( 'notifier' ),
			$this->get( 'fixer' ),
			new ServiceScanner()
		);
		add_action( 'admin_menu', array( $menu, 'register' ) );
	}

	/**
	 * Firewall: OUR OWN REST & healthz always work; XML-RPC handled above.
	 * Also blocks XML-RPC via htaccess-independent route if option active.
	 *
	 * @return void
	 */
	private function register_firewall(): void {
		// No global .htaccess writes here; that is fixer territory only.
	}

	/**
	 * Handler for admin_post_fwd_rescan: re-runs all scans so a fix that was
	 * just applied gets re-checked immediately.
	 *
	 * @return void
	 */
	public function handle_rescan_post(): void {
		check_admin_referer( 'fwd_rescan' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'farovation-wp-doctor' ) );
		}

		if ( ! $this->acquire_lock( 'scan' ) ) {
			wp_safe_redirect(
				add_query_arg( array( 'page' => 'fwd-diagnostics', 'rescan' => 'busy' ), admin_url( 'admin.php' ) )
			);
			exit;
		}

		try {
			$result = $this->get( 'scanner' )->run( array(), false );
		} catch ( \Throwable $e ) {
			Logger::error( 'Manual rescan failed', array( 'error' => $e->getMessage() ) );
			$this->release_lock( 'scan' );
			wp_safe_redirect(
				add_query_arg( array( 'page' => 'fwd-diagnostics', 'rescan' => 'error' ), admin_url( 'admin.php' ) )
			);
			exit;
		}
		$this->release_lock( 'scan' );

		update_option( 'fwd_last_scan', current_time( 'mysql' ), false );
		$this->report_to_central();

		wp_safe_redirect(
			add_query_arg(
				array( 'page' => 'fwd-diagnostics', 'rescan' => 'ok', 'persisted' => (int) $result['persisted'] ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Send the signed report to the central dashboard when enabled.
	 *
	 * @return void
	 */
	public function report_to_central(): void {
		$central = $this->get( 'central' );
		if ( $central && $central->enabled() ) {
			$central->report();
		}
	}

	/**
	 * Handler for admin_post_fwd_rollback.
	 *
	 * @return void
	 */
	public function handle_rollback_post(): void {
		$change_id = isset( $_POST['change_id'] ) ? (int) wp_unslash( $_POST['change_id'] ) : 0;
		check_admin_referer( 'fwd_rollback_' . $change_id );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'farovation-wp-doctor' ) );
		}
		if ( $change_id > 0 ) {
			$this->get( 'fixer' )->rollback( $change_id, 'Rolled back from admin UI.' );
			$this->report_to_central();
		}
		wp_safe_redirect(
			add_query_arg(
				array( 'page' => 'fwd-fixes', 'rolled' => $change_id ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handler for admin_post_fwd_fix (apply a fix to an event).
	 *
	 * @return void
	 */
	public function handle_fix_post(): void {
		$event_id = isset( $_POST['event_id'] ) ? (int) wp_unslash( $_POST['event_id'] ) : 0;
		$fix_id   = isset( $_POST['fix_id'] ) ? sanitize_key( wp_unslash( $_POST['fix_id'] ) ) : '';
		check_admin_referer( 'fwd_fix_' . $event_id );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'farovation-wp-doctor' ) );
		}

		$event = $this->get( 'events' )->find( $event_id );
		if ( ! $event ) {
			wp_die( esc_html__( 'Event not found.', 'farovation-wp-doctor' ) );
		}

		$rec   = json_decode( (string) $event->recommendation_json, true );
		$auto  = is_array( $rec ) && ! empty( $rec['fix'] ) ? (string) $rec['fix'] : $fix_id;
		$extra = is_array( $rec ) && isset( $rec['path_prefix'] ) ? array( 'path_prefix' => (string) $rec['path_prefix'] ) : array();

		$result = $this->get( 'fixer' )->apply( $auto, $event_id, $extra );

		if ( $result->is_success() ) {
			$this->report_to_central();
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => 'fwd-diagnostics',
					'fixed' => $result->status(),
				),
				admin_url( 'admin.php' )
			) . '#fwd-' . $event_id
		);
		exit;
	}

	/**
	 * Handler for admin_post_fwd_dryrun (safe preview of a fix).
	 *
	 * @return void
	 */
	public function handle_dryrun_post(): void {
		$event_id = isset( $_POST['event_id'] ) ? (int) wp_unslash( $_POST['event_id'] ) : 0;
		$fix_id   = isset( $_POST['fix_id'] ) ? sanitize_key( wp_unslash( $_POST['fix_id'] ) ) : '';
		check_admin_referer( 'fwd_dryrun_' . $event_id );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'farovation-wp-doctor' ) );
		}

		$event = $this->get( 'events' )->find( $event_id );
		if ( ! $event ) {
			wp_die( esc_html__( 'Event not found.', 'farovation-wp-doctor' ) );
		}
		$rec   = json_decode( (string) $event->recommendation_json, true );
		$auto  = is_array( $rec ) && ! empty( $rec['fix'] ) ? (string) $rec['fix'] : $fix_id;
		$extra = is_array( $rec ) && isset( $rec['path_prefix'] ) ? array( 'path_prefix' => (string) $rec['path_prefix'] ) : array();

		$result = $this->get( 'fixer' )->dry_run( $auto, $event_id, $extra );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => 'fwd-diagnostics',
					'preview' => $result->status(),
					'msg'     => rawurlencode( $result->message() ),
					'detail'  => $event_id,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Simple cross-process lock for cron jobs.
	 *
	 * @param string $name Lock name.
	 * @return bool
	 */
	private function acquire_lock( string $name ): bool {
		$key   = 'fwd_lock_' . $name;
		$value = microtime( true );
		$ok    = add_option( $key, $value, '', 'no' );
		if ( ! $ok ) {
			$old = get_option( $key, 0 );
			if ( ( microtime( true ) - (float) $old ) > 30 * MINUTE_IN_SECONDS ) {
				update_option( $key, $value, false );
				return true;
			}
			return false;
		}
		return true;
	}

	/**
	 * Release a cron lock.
	 *
	 * @param string $name Lock name.
	 * @return void
	 */
	private function release_lock( string $name ): void {
		delete_option( 'fwd_lock_' . $name );
	}

	/**
	 * Service accessor.
	 *
	 * @param string $key Service key.
	 * @return mixed
	 */
	public function get( string $key ) {
		return $this->services[ $key ] ?? null;
	}
}
