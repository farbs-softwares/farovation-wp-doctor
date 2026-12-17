<?php
/**
 * Admin menu registration.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Admin;

use Farovation\WpDoctor\Contracts\ChangeRepository;
use Farovation\WpDoctor\Contracts\EventRepository;
use Farovation\WpDoctor\Contracts\MetricsRepository;
use Farovation\WpDoctor\Detection\ServiceScanner;
use Farovation\WpDoctor\Email\Notifier;
use Farovation\WpDoctor\Fixes\FixManager;
use Farovation\WpDoctor\Health\HealthScore;
use Farovation\WpDoctor\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's admin menu and wires the pages.
 */
final class Menu {

	const CAPABILITY = 'manage_options';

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
	 * Changes.
	 *
	 * @var ChangeRepository
	 */
	private $changes;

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
	 * Fix manager.
	 *
	 * @var FixManager
	 */
	private $fixer;

	/**
	 * Service scanner.
	 *
	 * @var ServiceScanner
	 */
	private $services;

	/**
	 * Constructor.
	 *
	 * @param EventRepository   $events  Events.
	 * @param MetricsRepository $metrics Metrics.
	 * @param ChangeRepository  $changes Changes.
	 * @param HealthScore       $health  Health.
	 * @param Notifier          $notifier Notifier.
	 * @param FixManager        $fixer   Fixer.
	 * @param ServiceScanner    $services Services.
	 */
	public function __construct(
		EventRepository $events,
		MetricsRepository $metrics,
		ChangeRepository $changes,
		HealthScore $health,
		Notifier $notifier,
		FixManager $fixer,
		ServiceScanner $services
	) {
		$this->events   = $events;
		$this->metrics  = $metrics;
		$this->changes  = $changes;
		$this->health   = $health;
		$this->notifier = $notifier;
		$this->fixer    = $fixer;
		$this->services = $services;
	}

	/**
	 * Hook admin_menu.
	 *
	 * @return void
	 */
	public function register(): void {
		add_menu_page(
			__( 'WP Doctor', 'farovation-wp-doctor' ),
			__( 'WP Doctor', 'farovation-wp-doctor' ),
			Capabilities::required(),
			'fwd-status',
			array( $this, 'render_status' ),
			'dashicons-heart',
			81
		);

		add_submenu_page(
			'fwd-status',
			__( 'Status', 'farovation-wp-doctor' ),
			__( 'Status', 'farovation-wp-doctor' ),
			Capabilities::required(),
			'fwd-status',
			array( $this, 'render_status' )
		);

		add_submenu_page(
			'fwd-status',
			__( 'Diagnostics', 'farovation-wp-doctor' ),
			__( 'Diagnostics', 'farovation-wp-doctor' ),
			Capabilities::required(),
			'fwd-diagnostics',
			array( $this, 'render_diagnostics' )
		);

		add_submenu_page(
			'fwd-status',
			__( 'Fixes', 'farovation-wp-doctor' ),
			__( 'Fixes', 'farovation-wp-doctor' ),
			Capabilities::required(),
			'fwd-fixes',
			array( $this, 'render_fixes' )
		);

		add_submenu_page(
			'fwd-status',
			__( 'Services', 'farovation-wp-doctor' ),
			__( 'Services', 'farovation-wp-doctor' ),
			Capabilities::required(),
			'fwd-services',
			array( $this, 'render_services' )
		);

		add_submenu_page(
			'fwd-status',
			__( 'Settings', 'farovation-wp-doctor' ),
			__( 'Settings', 'farovation-wp-doctor' ),
			Capabilities::required(),
			'fwd-settings',
			array( $this, 'render_settings' )
		);

		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Enqueue plugin styles (single small file, no heavy JS).
	 *
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public function assets( string $hook ): void {
		if ( 0 !== strpos( $hook, 'fwd-' ) && false === strpos( $hook, '_page_fwd-' ) ) {
			return;
		}
		wp_enqueue_style(
			'fwd-admin',
			FAROVATION_WP_DOCTOR_URL . 'assets/css/admin.css',
			array(),
			defined( 'FAROVATION_WP_DOCTOR_VERSION' ) ? FAROVATION_WP_DOCTOR_VERSION : '1.0.0'
		);
	}

	/**
	 * Status page renderer.
	 *
	 * @return void
	 */
	public function render_status(): void {
		$score      = $this->health->score();
		$breakdown  = $this->health->breakdown();
		$protected  = (array) get_option( 'fwd_protected_paths', array() );

		include FAROVATION_WP_DOCTOR_DIR . 'templates/admin/status.php';
	}

	/**
	 * Diagnostics page renderer.
	 *
	 * @return void
	 */
	public function render_diagnostics(): void {
		// Read-only GET filters; safe fields only (see wp_sanitize below).
		$filters = array(
			'severity' => isset( $_GET['severity'] ) ? sanitize_key( wp_unslash( $_GET['severity'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'status'   => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'open', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'limit'    => 100,
		);
		$events = $this->events->query( $filters );
		include FAROVATION_WP_DOCTOR_DIR . 'templates/admin/diagnostics.php';
	}

	/**
	 * Fixes page renderer.
	 *
	 * @return void
	 */
	public function render_fixes(): void {
		$changes = $this->changes->query( array( 'limit' => 100 ) );
		$catalogue = $this->fixer->catalogue();
		include FAROVATION_WP_DOCTOR_DIR . 'templates/admin/fixes.php';
	}

	/**
	 * Services page renderer.
	 *
	 * @return void
	 */
	public function render_services(): void {
		$services = $this->services->known_services();
		$protected = (array) get_option( 'fwd_protected_paths', array() );
		include FAROVATION_WP_DOCTOR_DIR . 'templates/admin/services.php';
	}

	/**
	 * Settings page renderer + handler. Nonce-protected save.
	 *
	 * @return void
	 */
	public function render_settings(): void {
		$central_test = null;
		// Handle save form and the "Test connection" button (nonce verified here).
		if ( isset( $_POST['fwd_settings_save'] ) || isset( $_POST['fwd_central_test'] ) ) {
			check_admin_referer( 'fwd_settings_save' );
			// Fields are sanitized in Settings::set via the controller; here we
			// delegate to the admin controller handler.
			$this->save_settings();
		}
		if ( isset( $_POST['fwd_central_test'] ) ) {
			$central_test = ( new \Farovation\WpDoctor\Integrations\CentralReporter(
				new \Farovation\WpDoctor\Support\Settings(),
				$this->events,
				$this->metrics,
				$this->health
			) )->report();
		}
		$settings = \Farovation\WpDoctor\Support\Settings::defaults();
		$current  = get_option( 'fwd_settings', array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}
		$current = array_merge( $settings, $current );
		$last_test = $this->notifier->last_test_time();
		include FAROVATION_WP_DOCTOR_DIR . 'templates/admin/settings.php';
	}

	/**
	 * Whether a service's paths are all included in the protected list.
	 *
	 * @param array<string,mixed> $service   Service definition.
	 * @param array<mixed>        $protected Protected paths.
	 * @return bool
	 */
	public function service_path_detected( array $service, array $protected ): bool {
		if ( empty( $service['paths'] ) ) {
			return true;
		}
		foreach ( (array) $service['paths'] as $path ) {
			if ( in_array( $path, $protected, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Persist sanitized settings from the settings form.
	 *
	 * @return void
	 */
	private function save_settings(): void {
		$allowed = array(
			'mode', 'auto_fix_low_risk',
			'email_enabled', 'email_to', 'email_bcc', 'email_from', 'email_from_name',
			'email_severity', 'email_silence_minutes', 'email_daily_report', 'email_daily_time',
			'email_weekly_report', 'email_max_per_day',
			'sampling_rate', 'slow_request_ms', 'monitor_admin', 'metrics_retention_days', 'events_retention_days',
			'bot_detection_enabled', 'bot_threshold_rpm', 'bot_threshold_pages',
			'bot_exclude_paths', 'protect_torob', 'protect_emalls', 'add_real_cron',
			'central_enabled', 'central_url', 'central_site_id', 'central_site_key', 'central_remote_actions',
			'server_agent_enabled', 'server_agent_path',
			'control_panel', 'hosting_env',
		);

		$values = array();
		foreach ( $allowed as $key ) {
			// Nonce verified by check_admin_referer() before this method runs (see render_settings()).
			if ( ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				continue;
			}
			$raw = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$values[ $key ] = is_array( $raw ) ? array_map( 'sanitize_text_field', $raw ) : sanitize_text_field( $raw );
		}

		// Boolean toggles.
		$bools = array( 'auto_fix_low_risk', 'email_enabled', 'email_daily_report', 'email_weekly_report', 'monitor_admin', 'bot_detection_enabled', 'protect_torob', 'protect_emalls', 'add_real_cron', 'central_enabled', 'server_agent_enabled' );
		foreach ( $bools as $b ) {
			$values[ $b ] = ! empty( $values[ $b ] );
		}

		// Fixed-choice field.
		if ( isset( $values['control_panel'] ) ) {
			$values['control_panel'] = in_array( (string) $values['control_panel'], array( 'cpanel', 'directadmin', 'other' ), true )
				? (string) $values['control_panel']
				: 'other';
		}
		if ( isset( $values['hosting_env'] ) ) {
			$values['hosting_env'] = in_array( (string) $values['hosting_env'], array( 'shared', 'vps' ), true )
				? (string) $values['hosting_env']
				: 'shared';
		}

		// Central URL: store an absolute http(s) URL without a trailing slash.
		if ( isset( $values['central_url'] ) ) {
			$raw_url = trim( (string) $values['central_url'] );
			$url     = esc_url_raw( $raw_url, array( 'http', 'https' ) );
			if ( '' === $url && '' !== $raw_url ) {
				// No scheme given — assume https.
				$url = esc_url_raw( 'https://' . $raw_url, array( 'http', 'https' ) );
			}
			$values['central_url'] = untrailingslashit( $url );
		}

		$settings = new \Farovation\WpDoctor\Support\Settings();

		// Keep the daily report cron aligned with the configured send time.
		if ( isset( $values['email_daily_time'] ) ) {
			$old_time = (string) $settings->get( 'email_daily_time', '07:00' );
			$new_time = (string) $values['email_daily_time'];
			if ( $old_time !== $new_time && preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', $new_time ) ) {
				\Farovation\WpDoctor\Plugin::instance()->reschedule_daily_report( $new_time );
			}
		}

		$settings->set( $values );

		add_settings_error( 'fwd', 'saved', __( 'Settings saved.', 'farovation-wp-doctor' ), 'updated' );
		settings_errors();
	}
}
