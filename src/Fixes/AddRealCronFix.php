<?php
/**
 * Add a real OS cron entry via the server agent (or write the marker).
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Fixes;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a real system cron line for wp-cron.php. When the server agent is
 * installed it performs the crontab edit on the server; otherwise it only
 * arms the plugin's internal cron marker so scans can confirm the scheduler
 * works. This fixer never edits WordPress files beyond an option marker.
 */
final class AddRealCronFix implements Fix {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'add-real-cron';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'Add real OS cron for wp-cron', 'farovation-wp-doctor' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Configures an OS-level scheduler to trigger wp-cron.php every 5 minutes, enabling reliable background jobs.', 'farovation-wp-doctor' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk(): string {
		return 'low';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_low_risk(): bool {
		return true;
	}

	/**
	 * The suggested crontab line.
	 *
	 * @return string
	 */
	private function cron_line(): string {
		$url = home_url( '/wp-cron.php' );
		// Curl with a timeout is safer than wget on most hosts.
		return '* * * * * curl -s -o /dev/null --max-time 120 "' . $url . '"';
	}

	/**
	 * {@inheritDoc}
	 */
	public function dry_run( FixRequest $request ): FixResult {
		$agent = $this->agent_available();

		if ( $agent ) {
			return FixResult::dry( sprintf(
				/* translators: %s: crontab line. */
				__( 'Would add cron line via server agent: %s', 'farovation-wp-doctor' ),
				$this->cron_line()
			) );
		}

		return FixResult::dry( sprintf(
			/* translators: %s: crontab line. */
			__( 'No server agent found. Instructions below, or add manually: %s', 'farovation-wp-doctor' ),
			$this->cron_line()
		) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply( FixRequest $request ): FixResult {
		$agent = $this->agent_available();

		if ( $agent ) {
			$result = $this->invoke_agent( array( 'action' => 'add-cron', 'line' => $this->cron_line() ) );
			if ( $result['ok'] ) {
				update_option( 'fwd_real_cron_marker', time(), false );
				return FixResult::ok( __( 'Real cron line has been added on the server.', 'farovation-wp-doctor' ) )->details_with_backup( '', 1 );
			}
			return FixResult::failed( (string) ( $result['error'] ?? __( 'Server agent failed to add cron.', 'farovation-wp-doctor' ) ) );
		}

		// Without an agent we still assert wp-cron runs via plugin cron, and
		// set the marker so future scans understand real cron may be missing.
		if ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON ) {
			return FixResult::skipped( __( 'WP-Cron is enabled via visits; real OS cron can be added manually on the server. No change made.', 'farovation-wp-doctor' ) );
		}

		update_option( 'fwd_real_cron_marker', time(), false );
		return FixResult::ok( __( 'Marked as handled. Add the crontab line on the server to complete the setup (see dry-run for the exact line).', 'farovation-wp-doctor' ) )->details_with_backup( '', 0 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function rollback( FixRequest $request ): FixResult {
		$agent = $this->agent_available();
		if ( $agent ) {
			$result = $this->invoke_agent( array( 'action' => 'remove-cron', 'line' => $this->cron_line() ) );
			if ( $result['ok'] ) {
				delete_option( 'fwd_real_cron_marker' );
				return FixResult::ok( __( 'Cron line removed via server agent.', 'farovation-wp-doctor' ) );
			}
			return FixResult::failed( (string) ( $result['error'] ?? __( 'Server agent failed to remove cron.', 'farovation-wp-doctor' ) ) );
		}

		delete_option( 'fwd_real_cron_marker' );
		return FixResult::ok( __( 'Cron marker cleared. Remove the crontab line manually if it was added.', 'farovation-wp-doctor' ) );
	}

	/**
	 * Whether the server agent endpoint is configured and reachable.
	 *
	 * @return bool
	 */
	private function agent_available(): bool {
		$path = (string) get_option( 'fwd_server_agent_path', '' );
		return '' !== $path && file_exists( $path ) && is_readable( $path );
	}

	/**
	 * Invoke the agent binary with a bounded JSON payload (agent is a
	 * dedicated, restricted runner shipped separately).
	 *
	 * @param array<string,mixed> $payload Payload.
	 * @return array{ok:bool,error:string}
	 */
	private function invoke_agent( array $payload ): array {
		$path = (string) get_option( 'fwd_server_agent_path', '' );
		if ( '' === $path || ! file_exists( $path ) || ! is_executable( $path ) ) {
			// Agent not executable from PHP — return descriptive error.
			return array( 'ok' => false, 'error' => __( 'Server agent not executable from WordPress.', 'farovation-wp-doctor' ) );
		}

		// SAFE: only a fixed set of actions is allowed by the agent.
		$allowed = array( 'add-cron', 'remove-cron' );
		if ( ! in_array( (string) $payload['action'], $allowed, true ) ) {
			return array( 'ok' => false, 'error' => __( 'Action not permitted by agent.', 'farovation-wp-doctor' ) );
		}

		$cmd = sprintf(
			'%s --json %s',
			escapeshellarg( $path ),
			escapeshellarg( wp_json_encode( $payload ) )
		);

		$output   = array();
		$exitcode = 0;
		exec( $cmd, $output, $exitcode );

		if ( 0 === $exitcode ) {
			return array( 'ok' => true, 'error' => '' );
		}
		return array( 'ok' => false, 'error' => implode( "\n", $output ) );
	}
}
