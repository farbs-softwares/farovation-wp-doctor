<?php
/**
 * Plugin Name:       Farovation WP Doctor
 * Plugin URI:        https://farovation.com/plugins/farovation-wp-doctor
 * Description:       Self-hosted WordPress & WooCommerce health, performance and security monitor with email alerts, safe auto-fixes and optional central reporting.
 * Version:           1.0.4
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Farovation
 * Author URI:        https://farovation.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       farovation-wp-doctor
 * Domain Path:       /languages
 * Network:           true
 *
 * @package Farovation_WpDoctor
 */

defined( 'ABSPATH' ) || exit;

define( 'FAROVATION_WP_DOCTOR_VERSION', '1.0.4' );
define( 'FAROVATION_WP_DOCTOR_FILE', __FILE__ );
define( 'FAROVATION_WP_DOCTOR_DIR', plugin_dir_path( __FILE__ ) );
define( 'FAROVATION_WP_DOCTOR_URL', plugin_dir_url( __FILE__ ) );
define( 'FAROVATION_WP_DOCTOR_MIN_PHP', '7.4' );
define( 'FAROVATION_WP_DOCTOR_MIN_WP', '6.4' );

// PHP version gate: abort early with a clear admin notice.
if ( version_compare( PHP_VERSION, FAROVATION_WP_DOCTOR_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html( sprintf(
				/* translators: 1: required PHP version, 2: current PHP version. */
				__( 'Farovation WP Doctor requires PHP %1$s or newer. Current PHP version is %2$s. The plugin has been deactivated.', 'farovation-wp-doctor' ),
				FAROVATION_WP_DOCTOR_MIN_PHP,
				PHP_VERSION
			) );
			echo '</p></div>';
		}
	);
	return;
}

require_once FAROVATION_WP_DOCTOR_DIR . 'src/autoload.php';

use Farovation\WpDoctor\Plugin;
use Farovation\WpDoctor\Support\Compat;

add_action( 'init', function () {
	load_plugin_textdomain(
		'farovation-wp-doctor',
		false,
		dirname( plugin_basename( FAROVATION_WP_DOCTOR_FILE ) ) . '/languages'
	);
} );

/**
 * Boot the plugin after all plugins are loaded so WooCommerce hooks are available.
 */
function farovation_wp_doctor_boot(): void {
	if ( ! Compat::is_wordpress_supported() ) {
		add_action(
			'admin_notices',
			static function () {
				echo '<div class="notice notice-error"><p>';
				echo esc_html( sprintf(
					/* translators: 1: required WordPress version, 2: current WordPress version. */
					__( 'Farovation WP Doctor requires WordPress %1$s or newer. Current version is %2$s.', 'farovation-wp-doctor' ),
					FAROVATION_WP_DOCTOR_MIN_WP,
					get_bloginfo( 'version' )
				) );
				echo '</p></div>';
			}
		);
		return;
	}

	Plugin::instance()->run();
}
add_action( 'plugins_loaded', 'farovation_wp_doctor_boot', 5 );

/**
 * Activation hook: register tables, cron schedules and defaults.
 */
function farovation_wp_doctor_activate(): void {
	$plugin = Plugin::instance();
	$plugin->activation();
}
register_activation_hook( __FILE__, 'farovation_wp_doctor_activate' );

/**
 * Deactivation hook: unschedule plugin cron jobs (keeps collected data).
 */
function farovation_wp_doctor_deactivate(): void {
	$plugin = Plugin::instance();
	$plugin->deactivation();
}
register_deactivation_hook( __FILE__, 'farovation_wp_doctor_deactivate' );