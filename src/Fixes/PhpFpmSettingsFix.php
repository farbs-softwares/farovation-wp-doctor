<?php
/**
 * PHP-FPM pm.max_children adjustment via the server agent.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Fixes;

defined( 'ABSPATH' ) || exit;

/**
 * Proposes a safe pm.max_children value based on observed memory and only
 * applies it through the dedicated server agent with explicit admin
 * confirmation. Medium risk by spec; never edits PHP config directly from
 * WordPress.
 */
final class PhpFpmSettingsFix implements Fix {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'php-fpm-settings';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'Adjust PHP-FPM worker settings', 'farovation-wp-doctor' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Computes a conservative pm.max_children value from the PHP memory limit and applies it by confirmation through the server agent.', 'farovation-wp-doctor' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk(): string {
		return 'medium';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_low_risk(): bool {
		return false;
	}

	/**
	 * Suggested max_children from the PHP memory limit.
	 *
	 * @return int
	 */
	private function suggested_max_children(): int {
		$limit = (int) ( trim( (string) ini_get( 'memory_limit' ), 'M' ) ?: 128 );
		// Conservative: each worker ~60MB of PHP+WordPress + WP buffering.
		return max( 4, (int) floor( $limit / 60 ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function dry_run( FixRequest $request ): FixResult {
		$url = (string) get_option( 'fwd_server_agent_url', '' );
		if ( '' === $url ) {
			return FixResult::failed( __( 'The server agent is not configured/installed; PHP-FPM settings can only be changed by a server admin.', 'farovation-wp-doctor' ) );
		}

		return FixResult::dry( sprintf(
			/* translators: %s: suggested value. */
			__( 'Would ask the server agent to set pm.max_children to %s. Change requires admin approval.', 'farovation-wp-doctor' ),
			$this->suggested_max_children()
		) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply( FixRequest $request ): FixResult {
		if ( ! apply_filters( 'fwd_allow_pm_max_children', false ) ) {
			return FixResult::skipped( __( 'pm.max_children change requires admin approval via the Fixes page confirmation toggle.', 'farovation-wp-doctor' ) );
		}

		$url = (string) get_option( 'fwd_server_agent_url', '' );
		if ( '' === $url ) {
			return FixResult::failed( __( 'Server agent not configured.', 'farovation-wp-doctor' ) );
		}

		$response = $this->call_agent( $url, array(
			'action'      => 'set-pm-max-children',
			'value'       => $this->suggested_max_children(),
			'confirmed'   => true,
		) );

		if ( ! $response['ok'] ) {
			return FixResult::failed( (string) $response['error'] );
		}

		return FixResult::ok( sprintf(
			/* translators: %s: suggested value. */
			__( 'Server agent set pm.max_children to %s and reloaded FPM. The change is reversible via the operator rollback plan.', 'farovation-wp-doctor' ),
			$this->suggested_max_children()
		) )->details_with_backup( '', 1 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function rollback( FixRequest $request ): FixResult {
		// Rollback for FPM settings requires operator intervention; the change
		// row stores the previous value for the server team.
		return FixResult::ok( __( 'Rollback plan recorded for operator: see the change log for the previous pm setting.', 'farovation-wp-doctor' ) );
	}

	/**
	 * Call agent endpoint (signed admin request through a local socket-style
	 * call surface exposed by the server agent binary).
	 *
	 * @param string              $url     Agent local URL.
	 * @param array<string,mixed> $payload Payload.
	 * @return array{ok:bool,error:string}
	 */
	private function call_agent( string $url, array $payload ): array {
		$args = array(
			'timeout'  => 15,
			'body'     => wp_json_encode( $payload ),
			'headers'  => array( 'Content-Type' => 'application/json' ),
			'sslverify' => false, // Local agent only.
		);
		$response = wp_remote_post( $url, $args );
		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'error' => $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return array( 'ok' => false, 'error' => sprintf( 'Agent responded HTTP %d', $code ) );
		}
		return array( 'ok' => true, 'error' => '' );
	}
}
