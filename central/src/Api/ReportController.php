<?php
/**
 * REST receiver for signed site reports.
 *
 * @package Farovation_WpDoctor_Central
 */

namespace Farovation\WpDoctor\Central\Api;

defined( 'ABSPATH' ) || exit;

/**
 * POST /wp-json/fwd-central/v1/reports — verifies signature, upserts the
 * site and stores the report row.
 */
final class ReportController {

	const NAMESPACE = 'fwd-central/v1';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/reports',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'receive' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Receive a signed report.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function receive( $request ) {
		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) || empty( $payload['site_id'] ) || empty( $payload['generated_at'] ) ) {
			return new \WP_Error( 'bad_payload', __( 'Invalid report payload.', 'farovation-wp-doctor-central' ), array( 'status' => 400 ) );
		}

		$site_id = sanitize_key( (string) $payload['site_id'] );
		$sites   = new \Farovation\WpDoctor\Central\Database\SiteRepository();
		$site    = $sites->find_by_site_id( $site_id );

		if ( ! $site || empty( $site->api_key ) ) {
			return new \WP_Error( 'unknown_site', __( 'This site is not registered.', 'farovation-wp-doctor-central' ), array( 'status' => 404 ) );
		}

		$verifier = new \Farovation\WpDoctor\Central\Security\Verifier();
		$sig      = (string) $request->get_header( 'X-FWD-Signature' );
		$ts       = (string) $request->get_header( 'X-FWD-Timestamp' );
		$nonce    = (string) $request->get_header( 'X-FWD-Nonce' );

		$check = $verifier->verify( $site_id, (string) $site->api_key, $payload, $ts, $nonce, $sig );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		// Upsert site (keeps label) and store the report row.
		$health = isset( $payload['health_score'] ) ? (int) $payload['health_score'] : 100;
		$sites->touch( $site_id, $health, wp_json_encode( $payload ) );

		$reports = new \Farovation\WpDoctor\Central\Database\ReportRepository();
		$reports->insert( $site_id, $health, $payload );

		return rest_ensure_response( array(
			'ok'    => true,
			'site'  => $site_id,
			'health' => $site->last_health,
		) );
	}
}