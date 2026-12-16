<?php
/**
 * Plugin Name:       Farovation WP Doctor Central
 * Description:       Central dashboard for Farovation WP Doctor: receives signed site reports, tracks per-site health history, sends aggregated emails and can trigger scans/fixes/rollbacks remotely.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Farovation
 * License:           GPL-2.0-or-later
 * Text Domain:       farovation-wp-doctor-central
 * Domain Path:       /languages
 *
 * @package Farovation_WpDoctor_Central
 */

defined( 'ABSPATH' ) || exit;

define( 'FWD_CENTRAL_VERSION', '1.0.0' );
define( 'FWD_CENTRAL_FILE', __FILE__ );
define( 'FWD_CENTRAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'FWD_CENTRAL_URL', plugin_dir_url( __FILE__ ) );

require_once FWD_CENTRAL_DIR . 'src/autoload.php';

use Farovation\WpDoctor\Central\Plugin;

/**
 * Boot the central plugin.
 */
function fwd_central_boot(): void {
	Plugin::instance()->run();
}
add_action( 'plugins_loaded', 'fwd_central_boot', 6 );

/**
 * Activation: tables + defaults.
 */
function fwd_central_activate(): void {
	Plugin::instance()->run();
	Plugin::instance()->activation();
}
register_activation_hook( __FILE__, 'fwd_central_activate' );

/**
 * Deactivation: remove scheduled aggregate.
 */
function fwd_central_deactivate(): void {
	wp_clear_scheduled_hook( 'fwd_central_daily' );
}
register_deactivation_hook( __FILE__, 'fwd_central_deactivate' );