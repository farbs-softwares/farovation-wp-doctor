<?php
/**
 * PHP error log scanner.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

use Farovation\WpDoctor\Support\Fingerprint;

defined( 'ABSPATH' ) || exit;

/**
 * Parses the PHP error log / WP_DEBUG log and groups recurring errors into
 * events. Only the last N lines are examined so scans stay cheap. Log files
 * may not be readable from WP on some hosts — handles that gracefully.
 */
final class ErrorsScanner implements Scanner {

	use ScannerHelpers;

	const MAX_SCAN_BYTES = 524288; // Read at most the last 512 KB.
	const MAX_LINES      = 2000;

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'errors';
	}

	/**
	 * {@inheritDoc}
	 */
	public function run( ScanContext $context ): array {
		$log_file = $this->resolve_log_file();

		if ( '' === $log_file || ! is_readable( $log_file ) ) {
			return $this->no_log_available_finding( $context, $log_file );
		}

		$tail = $this->tail( $log_file );

		if ( '' === $tail ) {
			return array();
		}

		$lines = preg_split( '/\r?\n/', $tail ) ?: array();
		$lines = array_slice( $lines, -self::MAX_LINES );

		// Group by a normalized signature.
		$groups = array();
		foreach ( $lines as $line ) {
			$parsed = $this->parse_error_line( $line );
			if ( ! $parsed ) {
				continue;
			}
			$key = $parsed['signature'];
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = $parsed + array( 'count' => 0, 'first_file' => $parsed['file'], 'first_line' => $parsed['line'] );
			}
			$groups[ $key ]['count']++;
		}

		$findings = array();
		foreach ( $groups as $signature => $group ) {
			if ( $group['count'] < 2 && 'critical' !== $group['type'] && 'fatal' !== $group['type'] && 'error' !== $group['type'] ) {
				continue; // Ignore one-off low severity lines.
			}

			$severity = $this->severity_for( $group );
			if ( 'info' === $severity ) {
				continue;
			}

			$findings[] = new ScanFinding(
				'errors/' . $group['type'],
				$severity,
				array(
					'signature'  => $group['signature'],
					'file'       => wp_normalize_path( $group['file'] ),
					'line'       => (int) $group['line'],
					'plugin'     => $this->plugin_from_file( $group['file'] ),
				),
				$this->title_for( $group ),
				$this->summary_for( $group ),
				array(
					'signature'     => $group['signature'],
					'file'          => wp_normalize_path( $group['file'] ),
					'line'          => (int) $group['line'],
					'plugin'        => $this->plugin_from_file( $group['file'] ),
					'count'         => (int) $group['count'],
					'message'       => $this->truncate( $group['message'], 300 ),
					'log_tail_bytes' => mb_strlen( $tail ),
				),
				$this->recommendation_for( $group )
			);
		}

		return $findings;
	}

	/**
	 * Locate the error log file.
	 *
	 * @return string
	 */
	private function resolve_log_file(): string {
		// Prefer the WP debug log path.
		if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) && is_file( WP_DEBUG_LOG ) ) {
			return WP_DEBUG_LOG;
		}
		$uploads = wp_upload_dir();
		$wp_debug = trailingslashit( $uploads['basedir'] ) . 'debug.log';
		if ( is_file( $wp_debug ) ) {
			return $wp_debug;
		}
		$default = trailingslashit( WP_CONTENT_DIR ) . 'debug.log';
		if ( is_file( $default ) ) {
			return $default;
		}
		$ini_log = ini_get( 'error_log' );
		if ( is_string( $ini_log ) && is_file( $ini_log ) ) {
			return $ini_log;
		}
		return '';
	}

	/**
	 * Read the tail of a possibly large log.
	 *
	 * @param string $file Log file path.
	 * @return string
	 */
	private function tail( string $file ): string {
		$size = (int) @filesize( $file );
		if ( $size <= 0 ) {
			return '';
		}

		$offset = max( 0, $size - self::MAX_SCAN_BYTES );
		$fp = @fopen( $file, 'r' );
		if ( false === $fp ) {
			return '';
		}
		fseek( $fp, $offset );
		$content = (string) stream_get_contents( $fp );
		fclose( $fp );

		return $content;
	}

	/**
	 * Parse one Apache/PHP style log line.
	 *
	 * @param string $line Line.
	 * @return array<string,string>|null
	 */
	private function parse_error_line( string $line ): ?array {
		$line = trim( $line );
		if ( '' === $line ) {
			return null;
		}

		// Apache error_log format: [day Mon dd HH:MM:SS yyyy] [error] Message...
		$apache = 1 === preg_match(
			'/^\[[^\]]+\]\s*\[(error|crit|alert|emerg|warning)\]\s*(.+)$/i',
			$line,
			$m
		);

		if ( $apache ) {
			list( , $level, $message ) = $m;
			return $this->build_parse_result(
				$this->classify_level( $level ),
				$message
			);
		}

		// PHP format example: [12-Dec-2026 10:20:30 UTC] PHP Warning: message in /file on line 5.
		$php = 1 === preg_match(
			'/^\[[^\]]+\]\s*PHP\s+(Fatal error|Parse error|Warning|Notice|Deprecated|Error|Undefined variable|Undefined function)\s*:\s*(.+)$/i',
			$line,
			$m2
		);

		if ( $php ) {
			list( , $level, $rest ) = $m2;
			return $this->build_parse_result(
				strtolower( $level ),
				$rest
			);
		}

		return null;
	}

	/**
	 * Extract file/line from a raw message tail.
	 *
	 * @param string $level Normalized level.
	 * @param string $message Message.
	 * @return array<string,string>
	 */
	private function build_parse_result( string $level, string $message ): array {
		$file = '';
		$line = '';

		if ( 1 === preg_match( '/ in ([^\s]+) on line (\d+)/', $message, $m ) ) {
			$file = $m[1];
			$line = $m[2];
		} elseif ( 1 === preg_match( '/ in (.+)$/', $message, $m2 ) ) {
			$file = trim( $m2[1] );
		}

		// Undefined function/error specifics.
		$message_clean = trim( (string) preg_replace( '/ in .+$/i', '', $message ) );

		return array(
			'type'      => $this->map_level_to_type( $level ),
			'message'   => $message_clean,
			'file'      => $file,
			'line'      => $line,
			'signature' => hash( 'sha256', $this->map_level_to_type( $level ) . '|' . $message_clean . '|' . basename( $file ) ),
		);
	}

	/**
	 * Classify raw level string into a normalized bucket.
	 *
	 * @param string $level Level.
	 * @return string
	 */
	private function classify_level( string $level ): string {
		$level = strtolower( trim( $level ) );
		if ( in_array( $level, array( 'critical', 'emerg', 'alert' ), true ) ) {
			return 'critical';
		}
		if ( 'error' === $level ) {
			return 'error';
		}
		return 'warning';
	}

	/**
	 * Map a PHP level to an event type suffix.
	 *
	 * @param string $level Level.
	 * @return string
	 */
	private function map_level_to_type( string $level ): string {
		if ( false !== strpos( $level, 'fatal' ) || false !== strpos( $level, 'parse' ) ) {
			return 'fatal';
		}
		if ( false !== strpos( $level, 'undefined' ) ) {
			return 'undefined';
		}
		if ( false !== strpos( $level, 'warning' ) || false !== strpos( $level, 'critical' ) || false !== strpos( $level, 'alert' ) ) {
			return 'warning';
		}
		if ( false !== strpos( $level, 'error' ) ) {
			return 'error';
		}
		return 'notice';
	}

	/**
	 * Severity for a parsed group.
	 *
	 * @param array<string,mixed> $group Group.
	 * @return string
	 */
	private function severity_for( array $group ): string {
		$type = $group['type'];
		if ( in_array( $type, array( 'fatal', 'critical' ), true ) ) {
			return 'critical';
		}
		if ( 'error' === $type || 'undefined' === $type ) {
			return 'high';
		}
		if ( 'warning' === $type ) {
			return (int) $group['count'] > 20 ? 'medium' : 'low';
		}
		return 'info';
	}

	/**
	 * Title.
	 *
	 * @param array<string,mixed> $group Group.
	 * @return string
	 */
	private function title_for( array $group ): string {
		$level_map = array(
			'fatal'     => __( 'Fatal PHP error', 'farovation-wp-doctor' ),
			'error'     => __( 'PHP error', 'farovation-wp-doctor' ),
			'warning'   => __( 'Recurring PHP warning', 'farovation-wp-doctor' ),
			'undefined' => __( 'Undefined function/variable', 'farovation-wp-doctor' ),
			'notice'    => __( 'PHP notice', 'farovation-wp-doctor' ),
			'critical'  => __( 'Critical PHP failure', 'farovation-wp-doctor' ),
		);
		return ( $level_map[ $group['type'] ] ?? __( 'PHP error', 'farovation-wp-doctor' ) ) . ' — ' . $this->truncate( $group['message'], 90 );
	}

	/**
	 * Summary.
	 *
	 * @param array<string,mixed> $group Group.
	 * @return string
	 */
	private function summary_for( array $group ): string {
		return sprintf(
			/* translators: 1: count, 2: file, 3: line. */
			__( 'This error occurred %1$s times in the recent log (file %2$s, line %3$s).', 'farovation-wp-doctor' ),
			number_format_i18n( (int) $group['count'] ),
			wp_normalize_path( $group['file'] ),
			(int) $group['line']
		);
	}

	/**
	 * Recommendation.
	 *
	 * @param array<string,mixed> $group Group.
	 * @return array<string,mixed>
	 */
	private function recommendation_for( array $group ): array {
		$rec = array(
			'action' => 'review-and-patch-error-source',
			'risk'   => 'low',
		);

		if ( 'undefined' === $group['type'] ) {
			$rec = array(
				'action' => 'safe-undefined-function-fallback',
				'risk'   => 'low',
				'fix'    => 'undefined-function-fallback',
				'note'   => __( 'Replace the undefined function with a guarded fallback and re-test.', 'farovation-wp-doctor' ),
			);
		}
		if ( 'fatal' === $group['type'] ) {
			$rec = array(
				'action' => 'fix-fatal-error-source',
				'risk'   => 'medium',
				'note'   => __( 'Fatal errors need code review; check the stated file and line for a missing dependency.', 'farovation-wp-doctor' ),
			);
		}
		return $rec;
	}

	/**
	 * Finding when log unavailable.
	 *
	 * @param ScanContext $context Context.
	 * @param string      $log_path Resolved path (empty when none).
	 * @return ScanFinding[]
	 */
	private function no_log_available_finding( ScanContext $context, string $log_path ): array {
		// Only surface this as low if WP_DEBUG_LOG is configured but unreadable.
		if ( '' === $log_path ) {
			return array();
		}

		return array(
			new ScanFinding(
				'errors/log_unreadable',
				'low',
				array( 'path' => wp_normalize_path( $log_path ) ),
				__( 'PHP error log is not readable by WordPress', 'farovation-wp-doctor' ),
				__( 'A debug.log file exists but WordPress cannot read it. Grant read access or centralize logs for the server agent.', 'farovation-wp-doctor' ),
				array( 'path' => wp_normalize_path( $log_path ) ),
				array(
					'action' => 'fix-log-permissions',
					'risk'   => 'low',
					'fix'    => 'server-agent-config',
				)
			),
		);
	}
}
