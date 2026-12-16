<?php
/**
 * Central admin menu + dashboard.
 *
 * @package Farovation_WpDoctor_Central
 */

namespace Farovation\WpDoctor\Central\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the central dashboard pages.
 */
final class Menu {

	/**
	 * Register menu pages (called on admin_menu).
	 *
	 * @return void
	 */
	public function register(): void {
		add_menu_page(
			__( 'WP Doctor Central', 'farovation-wp-doctor-central' ),
			__( 'WP Doctor', 'farovation-wp-doctor-central' ),
			'manage_options',
			'fwd-central',
			array( $this, 'render_overview' ),
			'dashicons-shield',
			81
		);
		add_submenu_page(
			'fwd-central',
			__( 'Sites', 'farovation-wp-doctor-central' ),
			__( 'Sites', 'farovation-wp-doctor-central' ),
			'manage_options',
			'fwd-central-sites',
			array( $this, 'render_sites' )
		);
		add_submenu_page(
			'fwd-central',
			__( 'Site detail', 'farovation-wp-doctor-central' ),
			__( 'Site detail', 'farovation-wp-doctor-central' ),
			'manage_options',
			'fwd-central-site',
			array( $this, 'render_site' )
		);
	}

	/**
	 * Register admin-post action handlers. Must be called outside admin_menu
	 * because admin-post.php never fires admin_menu.
	 *
	 * @return void
	 */
	public function register_actions(): void {
		add_action( 'admin_post_fwd_central_command', array( $this, 'handle_command' ) );
		add_action( 'admin_post_fwd_central_add_site', array( $this, 'handle_add_site' ) );
	}

	/**
	 * Overview page.
	 *
	 * @return void
	 */
	public function render_overview(): void {
		$sites  = ( new \Farovation\WpDoctor\Central\Database\SiteRepository() )->all( true );
		$healthy = 0;
		$needy   = 0;
		foreach ( $sites as $s ) {
			if ( (int) $s->last_health >= 85 ) {
				$healthy++;
			} else {
				$needy++;
			}
		}
		include FWD_CENTRAL_DIR . 'templates/admin/overview.php';
	}

	/**
	 * Sites list page.
	 *
	 * @return void
	 */
	public function render_sites(): void {
		$repo = new \Farovation\WpDoctor\Central\Database\SiteRepository();
		$sites = $repo->all();
		include FWD_CENTRAL_DIR . 'templates/admin/sites.php';
	}

	/**
	 * Site detail page (+ remote actions).
	 *
	 * @return void
	 */
	public function render_site(): void {
		$id   = isset( $_GET['id'] ) ? (int) wp_unslash( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$site = ( new \Farovation\WpDoctor\Central\Database\SiteRepository() )->find( $id );
		if ( ! $site ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Site not found', 'farovation-wp-doctor-central' ) . '</h1></div>';
			return;
		}
		$reports = ( new \Farovation\WpDoctor\Central\Database\ReportRepository() )->recent( (string) $site->site_id, 30 );
		$recorded = isset( $_GET['recorded'] ) ? sanitize_text_field( wp_unslash( $_GET['recorded'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		include FWD_CENTRAL_DIR . 'templates/admin/site.php';
	}

	/**
	 * Handle add/edit site form.
	 *
	 * @return void
	 */
	public function handle_add_site(): void {
		check_admin_referer( 'fwd_central_add_site' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'farovation-wp-doctor-central' ) );
		}

		$site_id  = sanitize_key( (string) wp_unslash( $_POST['site_id'] ?? '' ) );
		$site_url = esc_url_raw( (string) wp_unslash( $_POST['site_url'] ?? '' ) );
		$label    = sanitize_text_field( (string) wp_unslash( $_POST['label'] ?? '' ) );
		$api_key  = sanitize_key( (string) wp_unslash( $_POST['api_key'] ?? '' ) );

		if ( '' === $api_key ) {
			$api_key = bin2hex( random_bytes( 32 ) );
		}

		( new \Farovation\WpDoctor\Central\Database\SiteRepository() )->upsert( $site_id, $site_url, $label, $api_key );

		wp_safe_redirect(
			add_query_arg( array( 'page' => 'fwd-central-sites', 'added' => $site_id ), admin_url( 'admin.php' ) )
		);
		exit;
	}

	/**
	 * Handle a remote command (scan/fix/rollback) from the site detail page.
	 *
	 * @return void
	 */
	public function handle_command(): void {
		$site_id = (int) wp_unslash( $_POST['site_id'] ?? 0 );
		check_admin_referer( 'fwd_central_command_' . $site_id );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'farovation-wp-doctor-central' ) );
		}

		$site   = ( new \Farovation\WpDoctor\Central\Database\SiteRepository() )->find( $site_id );
		$action = isset( $_POST['action_type'] ) ? sanitize_key( wp_unslash( $_POST['action_type'] ) ) : '';
		$target = isset( $_POST['target'] ) ? (int) wp_unslash( $_POST['target'] ) : 0;

		if ( ! $site ) {
			wp_die( esc_html__( 'Site not found.', 'farovation-wp-doctor-central' ) );
		}

		$client = new \Farovation\WpDoctor\Central\Api\RemoteClient();
		$result = $client->call( $site, $action, $target );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'     => 'fwd-central-site',
					'id'       => $site_id,
					'recorded' => $result['ok'] ? ( is_array( $result['body'] ) ? (string) ( $result['body']['status'] ?? $result['body']['message'] ?? 'ok' ) : 'ok' ) : 'FAILED: ' . ( $result['error'] ?? 'unknown' ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}