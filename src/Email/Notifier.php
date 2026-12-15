<?php
/**
 * Email notifier: routes events to messages with dedup, throttling and caps.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Email;

use Farovation\WpDoctor\Support\Settings;
use Farovation\WpDoctor\Support\Severity;

defined( 'ABSPATH' ) || exit;

/**
 * Decides and sends emails for events. Critical/high → immediate email
 * (subject to silence window), medium → periodic report, low → daily digest.
 * Handles from-name, BCC, daily cap and failure logging.
 */
final class Notifier {

	const TEST_OPTION = 'fwd_last_test_mail';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Email state tracker.
	 *
	 * @var EmailState
	 */
	private $email_state;

	/**
	 * Renderer.
	 *
	 * @var Renderer
	 */
	private $renderer;

	/**
	 * Constructor.
	 *
	 * @param Settings   $settings Settings.
	 * @param EmailState $state    Email state.
	 * @param Renderer   $renderer Renderer.
	 */
	public function __construct( Settings $settings, EmailState $state, Renderer $renderer ) {
		$this->settings    = $settings;
		$this->email_state = $state;
		$this->renderer    = $renderer;
	}

	/**
	 * Whether email is globally enabled.
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return (bool) $this->settings->get( 'email_enabled', true );
	}

	/**
	 * Primary recipients.
	 *
	 * @return string[]
	 */
	public function recipients(): array {
		$to  = (string) $this->settings->get( 'email_to', '' );
		$bcc = (string) $this->settings->get( 'email_bcc', '' );

		$emails = array_filter( array_map( 'trim', array_merge(
			preg_split( '/[,;]/', $to ) ?: array(),
			preg_split( '/[,;]/', $bcc ) ?: array()
		) ) );

		return array_values( array_unique( array_filter( $emails, static function ( $e ) {
			return is_email( $e );
		} ) ) );
	}

	/**
	 * Send an immediate alert for an event.
	 *
	 * @param array<string,mixed> $event Event payload: type,severity,fingerprint,title,evidence,recommendation.
	 * @return bool True if sent.
	 */
	public function notify_event( array $event ): bool {
		if ( ! $this->enabled() ) {
			return false;
		}

		$severity = (string) ( $event['severity'] ?? 'medium' );

		// Only critical/high go out immediately.
		$allowed_severities = (array) $this->settings->get( 'email_severity', array( 'critical', 'high' ) );
		if ( ! in_array( $severity, $allowed_severities, true ) ) {
			return false;
		}

		// Daily cap.
		$max = (int) $this->settings->get( 'email_max_per_day', 20 );
		if ( $max > 0 && $this->email_state->today_count() >= $max ) {
			return false;
		}

		$silence_minutes = (int) $this->settings->get( 'email_silence_minutes', 30 );
		$fingerprint     = (string) ( $event['fingerprint'] ?? '' );

		if ( ! $this->email_state->allow_send( $fingerprint, $severity, $silence_minutes * MINUTE_IN_SECONDS ) ) {
			return false; // Dedup within silence window.
		}

		$message = $this->renderer->alert( $this->compose_event( $event ) );
		return $this->send( $message['subject'], $message['html'], $message['text'] );
	}

	/**
	 * Send the daily digest.
	 *
	 * @param array<string,mixed> $sections Sections.
	 * @return bool
	 */
	public function send_daily( array $sections ): bool {
		if ( ! $this->enabled() ) {
			return false;
		}
		$message = $this->renderer->daily( $sections );
		return $this->send( $message['subject'], $message['html'], $message['text'] );
	}

	/**
	 * Send a test mail.
	 *
	 * @return bool
	 */
	public function send_test(): bool {
		if ( ! $this->enabled() ) {
			return false;
		}
		$message  = $this->renderer->test();
		$sent     = $this->send( $message['subject'], $message['html'], $message['text'] );
		update_option( self::TEST_OPTION, current_time( 'mysql', true ), false );
		return $sent;
	}

	/**
	 * Format one event into the renderer payload.
	 *
	 * @param array<string,mixed> $event Event.
	 * @return array<string,mixed>
	 */
	private function compose_event( array $event ): array {
		$recommendation = (array) ( $event['recommendation'] ?? array() );

		$evidence = (array) ( $event['evidence'] ?? array() );
		// NEVER include raw IP or raw user agent in email output: hashes only.
		$safe_evidence = array();
		foreach ( $evidence as $key => $value ) {
			if ( in_array( $key, array( 'ip', 'user_agent', 'raw_ip', 'token', 'password' ), true ) ) {
				continue;
			}
			$safe_evidence[ $key ] = $value;
		}

		$fix_status = __( 'No auto-fix', 'farovation-wp-doctor' );
		if ( ! empty( $recommendation['fix'] ) ) {
			$fix_status = sprintf(
				/* translators: %s: fix id. */
				__( 'Available: %s (requires approval or auto-fix mode)', 'farovation-wp-doctor' ),
				$recommendation['fix']
			);
		}

		return array(
			'severity'    => (string) ( $event['severity'] ?? 'medium' ),
			'title'       => (string) ( $event['title'] ?? '' ),
			'detected_at' => current_time( 'mysql' ),
			'evidence'    => $safe_evidence,
			'cause'       => (string) ( $recommendation['note'] ?? $event['summary'] ?? '' ),
			'route'       => (string) ( $evidence['route'] ?? '-' ),
			'risk'        => (string) ( $recommendation['risk'] ?? '-' ),
			'impact'      => current_time( 'c' ),
			'action'      => (string) ( $recommendation['action'] ?? '' ),
			'fix_status'  => $fix_status,
			'rollback'    => (string) ( $event['rollback_reference'] ?? '-' ),
			'next_check'  => (string) ( $event['next_check'] ?? '-' ),
		);
	}

	/**
	 * Actually send via wp_mail with safe headers. Returns success.
	 *
	 * @param string $subject Subject.
	 * @param string $html    HTML body.
	 * @param string $text    Plain text body.
	 * @return bool
	 */
	private function send( string $subject, string $html, string $text ): bool {
		$to = $this->recipients();
		if ( empty( $to ) ) {
			\Farovation\WpDoctor\Logging\Logger::warning( 'Email attempted with no recipients', array( 'subject' => $subject ) );
			return false;
		}

		$from     = (string) $this->settings->get( 'email_from', '' );
		$fromname = (string) $this->settings->get( 'email_from_name', '' );

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
		);
		if ( '' !== $from && is_email( $from ) ) {
			$headers[] = 'From: ' . ( '' !== $fromname ? $fromname . ' ' : '' ) . '<' . $from . '>';
		}

		$ok = wp_mail( $to, $subject, $html, $headers );

		if ( ! $ok ) {
			\Farovation\WpDoctor\Logging\Logger::error( 'Email send failed (wp_mail returned false)', array(
				'subject' => substr( $subject, 0, 120 ),
				'to_count' => count( $to ),
			) );
		} else {
			\Farovation\WpDoctor\Logging\Logger::debug( 'Email sent', array(
				'subject' => substr( $subject, 0, 120 ),
				'to_count' => count( $to ),
			) );
		}

		return $ok;
	}

	/**
	 * Timestamp of last test send.
	 *
	 * @return string
	 */
	public function last_test_time(): string {
		return (string) get_option( self::TEST_OPTION, '' );
	}
}
