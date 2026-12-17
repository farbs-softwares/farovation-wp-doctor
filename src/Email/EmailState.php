<?php
/**
 * Email deduplication and throttling state.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Tracks the last email sent per fingerprint so identical alerts are not sent
 * more than once per silence window, and keeps a daily counter for a cap on
 * total outbound emails.
 */
final class EmailState {

	const OPTIONS = 'fwd_email_state';

	/**
	 * Full state array (persisted as one option).
	 *
	 * @return array<string,mixed>
	 */
	private function state(): array {
		$state = get_option( self::OPTIONS, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Check whether a fingerprint may be sent now (without marking it sent).
	 *
	 * @param string $fingerprint     Event fingerprint.
	 * @param string $severity        Severity for later comparison.
	 * @param int    $silence_seconds Silence window.
	 * @return bool True if sending is allowed (not recently sent, or severity rose).
	 */
	public function should_send( string $fingerprint, string $severity, int $silence_seconds ): bool {
		$state = $this->state();
		$last  = isset( $state['last'][ $fingerprint ] ) ? $state['last'][ $fingerprint ] : null;

		if ( $last ) {
			$elapsed = time() - (int) $last['at'];
			$allowed = $elapsed >= $silence_seconds;

			// Severity escalation triggers a new email even within the window.
			$escalated = \Farovation\WpDoctor\Support\Severity::weight( $severity ) > \Farovation\WpDoctor\Support\Severity::weight( (string) $last['severity'] );

			if ( ! $allowed && ! $escalated ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check / mark a fingerprint as sent at "now".
	 *
	 * @param string $fingerprint Event fingerprint.
	 * @param string $severity    Severity for later comparison.
	 * @param int    $silence_seconds Silence window.
	 * @return bool True if sending is allowed (not recently sent, or severity rose).
	 */
	public function allow_send( string $fingerprint, string $severity, int $silence_seconds ): bool {
		if ( ! $this->should_send( $fingerprint, $severity, $silence_seconds ) ) {
			return false;
		}

		$this->mark_sent( $fingerprint, $severity );
		return true;
	}

	/**
	 * Record a send.
	 *
	 * @param string $fingerprint Fingerprint.
	 * @param string $severity    Severity.
	 * @return void
	 */
	public function mark_sent( string $fingerprint, string $severity ): void {
		$state = $this->state();
		$state['last'][ $fingerprint ] = array(
			'at'       => time(),
			'severity' => $severity,
		);
		$state['count_today'] = isset( $state['count_today'] ) && ( time() - (int) $state['count_date'] ) < DAY_IN_SECONDS
			? (int) $state['count_today'] + 1
			: 1;
		$state['count_date'] = time();

		update_option( self::OPTIONS, $state, false );
	}

	/**
	 * Emails sent today.
	 *
	 * @return int
	 */
	public function today_count(): int {
		$state = $this->state();
		if ( isset( $state['count_date'] ) && ( time() - (int) $state['count_date'] ) < DAY_IN_SECONDS ) {
			return (int) $state['count_today'];
		}
		return 0;
	}
}
