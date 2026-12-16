<?php
/**
 * Central plugin composition root.
 *
 * @package Farovation_WpDoctor_Central
 */

namespace Farovation\WpDoctor\Central;

defined( 'ABSPATH' ) || exit;

/**
 * Wires schema, REST receiver, dashboard and aggregator email.
 */
final class Plugin {

	const SCHEDULE_AGGREGATE = 'fwd_central_daily';

	/**
	 * Singleton.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Singleton accessor.
	 *
	 * @return self
	 */
	public static function instance(): self {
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
	 * Boot.
	 *
	 * @return void
	 */
	public function run(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		// Admin-post handlers must be registered at boot: admin-post.php never
		// fires admin_menu, so they cannot be attached from inside that hook.
		$menu = new Admin\Menu();
		$menu->register_actions();
		add_action( 'admin_menu', array( $menu, 'register' ) );

		add_filter(
			'cron_schedules',
			static function ( $schedules ) {
				$schedules['fwd_central_daily'] = array(
					'interval' => DAY_IN_SECONDS,
					'display'  => __( 'Farovation WP Doctor Central: daily', 'farovation-wp-doctor-central' ),
				);
				return $schedules;
			}
		);
		add_action( self::SCHEDULE_AGGREGATE, array( $this, 'cron_aggregate' ) );
	}

	/**
	 * Activation.
	 *
	 * @return void
	 */
	public function activation(): void {
		( new Database\Schema() )->install();
		if ( ! wp_next_scheduled( self::SCHEDULE_AGGREGATE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'fwd_central_daily', self::SCHEDULE_AGGREGATE );
		}
	}

	/**
	 * Register REST receiver route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		( new Api\ReportController() )->register_routes();
	}

	/**
	 * Daily aggregate email.
	 *
	 * @return void
	 */
	public function cron_aggregate(): void {
		( new Email\Aggregator() )->send_daily();
	}
}