<?php
/**
 * Option-based settings manager for the plugin.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Support;

/**
 * Settings manager. Stores a single serialized option array so the option
 * lookups are cheap and network-safe.
 */
final class Settings {

	const OPTION = 'fwd_settings';
	const VERSION = '1.0.0';

	/**
	 * Default settings merged over user values.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			// Modes.
			'mode'                     => 'monitor', // monitor|recommend|autofix.
			'auto_fix_low_risk'        => false,

			// Email settings.
			'email_enabled'            => true,
			'email_to'                 => '',
			'email_bcc'                => '',
			'email_from'               => '',
			'email_from_name'          => '',
			'email_severity'           => array( 'critical', 'high' ),
			'email_silence_minutes'    => 30,
			'email_daily_report'       => true,
			'email_daily_time'         => '07:00',
			'email_weekly_report'      => true,
			'email_max_per_day'        => 20,

			// Monitoring.
			'sampling_rate'            => 1,       // Percent of front-end requests.
			'slow_request_ms'          => 1500,    // Threshold for "slow".
			'monitor_admin'            => true,
			'metrics_retention_days'   => 1,       // Metrics kept 24h by default.
			'events_retention_days'    => 90,

			// Crawl & bot detection.
			'bot_detection_enabled'    => true,
			'bot_threshold_rpm'        => 60,      // Requests per minute per IP.
			'bot_threshold_pages'      => 80,      // Distinct URLs per hour per IP.
			'bot_exclude_paths'        => array(
				'/wp-json/wcpe/v1/products',
				'/wp-json/torob-api/v1/',
				'/wc-api/',
				'/wp-json/wc/v3/',
				'/wp-json/wc/store/',
				'/wp-admin/admin-ajax.php',
			),

			// Torob / Emalls protection.
			'protect_torob'            => true,
			'protect_emalls'           => true,

			// WP-Cron / auto-fix.
			'add_real_cron'            => false,

			// Central reporting.
			'central_enabled'          => false,
			'central_url'              => '',
			'central_site_id'          => '',
			'central_site_key'         => '',
			'central_remote_actions'   => false,

			// Server agent.
			'server_agent_enabled'     => false,
			'server_agent_path'        => '/usr/local/farovation-wp-doctor/agent',

			// Capability.
			'capability'               => 'manage_options',

			// Hosting control panel (used to tailor remedy menus).
			'control_panel'           => 'other', // cpanel|directadmin|other.

			// Hosting tier: shared (no shell/root) vs vps/dedicated.
			'hosting_env'             => 'shared', // shared|vps.
		);
	}

	/**
	 * Get a settings value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default when unset.
	 * @return mixed
	 */
	public function get( string $key, $default = null ) {
		$values = $this->all();
		return array_key_exists( $key, $values ) ? $values[ $key ] : $default;
	}

	/**
	 * Cached migrate() state (skip the version check after the first call
	 * of each request — all() runs on every get()).
	 *
	 * @var bool|null
	 */
	private static $migrated = null;

	/**
	 * One-time settings upgrade.
	 *
	 * @return void
	 */
	private function migrate(): void {
		if ( null !== self::$migrated ) {
			return;
		}
		self::$migrated = true;

		$version = get_option( self::OPTION . '_version', '0' );
		if ( version_compare( (string) $version, self::VERSION, '<' ) ) {
			update_option( self::OPTION . '_version', self::VERSION, false );
		}
	}

	/**
	 * Get the whole merged settings array.
	 *
	 * @return array<string,mixed>
	 */
	public function all(): array {
		$this->migrate();

		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Set one or more settings.
	 *
	 * @param array<string,mixed> $values Key/value pairs to set.
	 */
	public function set( array $values ): void {
		$merged = array_merge( $this->all(), $values );
		update_option( self::OPTION, $merged, false );
		wp_cache_delete( self::OPTION, 'options' );
	}

	/**
	 * Reset all settings to defaults.
	 */
	public function reset(): void {
		delete_option( self::OPTION );
		delete_option( self::OPTION . '_version' );
		self::$migrated = null;
	}
}
