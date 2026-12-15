<?php
/**
 * Plugin internal logging with size limiting.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Logging;

defined( 'ABSPATH' ) || exit;

/**
 * File-based logger that never logs credentials, tokens or order content.
 * Writes into wp-content/uploads/fwd/logs by default if the directory is
 * writable and refuses to log above a size limit.
 */
final class Logger {

	const LOG_PREFIX       = 'fwd-';
	const MAX_LOG_BYTES    = 2097152; // 2 MB per file.
	const MAX_FILES        = 5;

	/**
	 * Directory where logs are stored.
	 *
	 * @return string
	 */
	public static function log_dir(): string {
		$upload        = wp_upload_dir();
		$dir           = trailingslashit( $upload['basedir'] ) . 'fwd/logs';
		$from_settings = get_option( 'fwd_log_dir', '' );
		if ( is_string( $from_settings ) && '' !== trim( $from_settings ) ) {
			$dir = untrailingslashit( trim( (string) $from_settings ) );
		}
		return $dir;
	}

	/**
	 * Write a structured log line. Redacts sensitive keys automatically.
	 *
	 * @param string       $level   Level: debug|info|warning|error.
	 * @param string       $message Message.
	 * @param array<mixed> $context Context (never contains secrets after scrub).
	 * @return void
	 */
	public static function log( string $level, string $message, array $context = array() ): void {
		$dir = self::log_dir();

		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! is_writable( $dir ) ) {
			return;
		}

		self::rotate_if_needed( $dir );

		$line = sprintf(
			"[%s] %s %s %s\n",
			gmdate( 'Y-m-d H:i:s' ),
			strtoupper( substr( sanitize_key( $level ), 0, 8 ) ),
			$message,
			$context ? wp_json_encode( self::scrub( $context ) ) : ''
		);

		$file = $dir . '/current.log';
		$fp   = @fopen( $file, 'a' );
		if ( false === $fp ) {
			return;
		}
		flock( $fp, LOCK_EX );
		fwrite( $fp, $line );
		flock( $fp, LOCK_UN );
		fclose( $fp );
	}

	/**
	 * Debug level helper.
	 *
	 * @param string       $message Message.
	 * @param array<mixed> $context Context.
	 * @return void
	 */
	public static function debug( string $message, array $context = array() ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			self::log( 'debug', $message, $context );
		}
	}

	/**
	 * Info level helper.
	 *
	 * @param string       $message Message.
	 * @param array<mixed> $context Context.
	 * @return void
	 */
	public static function info( string $message, array $context = array() ): void {
		self::log( 'info', $message, $context );
	}

	/**
	 * Warning level helper.
	 *
	 * @param string       $message Message.
	 * @param array<mixed> $context Context.
	 * @return void
	 */
	public static function warning( string $message, array $context = array() ): void {
		self::log( 'warning', $message, $context );
	}

	/**
	 * Error level helper.
	 *
	 * @param string       $message Message.
	 * @param array<mixed> $context Context.
	 * @return void
	 */
	public static function error( string $message, array $context = array() ): void {
		self::log( 'error', $message, $context );
	}

	/**
	 * Remove secret-ish keys from any context array.
	 *
	 * @param array<mixed> $context Context.
	 * @return array<mixed>
	 */
	private static function scrub( array $context ): array {
		$sensitive = array( 'password', 'pass', 'token', 'secret', 'authorization', 'api_key', 'apikey', 'key', 'nonce', 'cookie' );
		foreach ( $context as $key => $value ) {
			if ( is_array( $value ) ) {
				$context[ $key ] = self::scrub( $value );
				continue;
			}
			if ( in_array( strtolower( (string) $key ), $sensitive, true ) ) {
				$context[ $key ] = '[redacted]';
			}
		}
		return $context;
	}

	/**
	 * Rotate current.log into numbered files and keep only MAX_FILES.
	 *
	 * @param string $dir Log dir.
	 * @return void
	 */
	private static function rotate_if_needed( string $dir ): void {
		$current = $dir . '/current.log';
		if ( ! file_exists( $current ) ) {
			return;
		}
		if ( filesize( $current ) < self::MAX_LOG_BYTES ) {
			return;
		}

		// Drop the oldest.
		$oldest = $dir . '/fwd-' . self::MAX_FILES . '.log';
		if ( file_exists( $oldest ) ) {
			@unlink( $oldest );
		}
		// Shift.
		for ( $i = self::MAX_FILES - 1; $i >= 1; $i-- ) {
			$from = $dir . '/fwd-' . $i . '.log';
			$to   = $dir . '/fwd-' . ( $i + 1 ) . '.log';
			if ( file_exists( $from ) ) {
				@rename( $from, $to );
			}
		}
		@rename( $current, $dir . '/fwd-1.log' );
	}

	/**
	 * Total log directory contents in bytes.
	 *
	 * @return int
	 */
	public static function total_bytes(): int {
		$dir  = self::log_dir();
		$sum  = 0;
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		foreach ( glob( $dir . '/*.log' ) ?: array() as $file ) {
			$sum += (int) @filesize( $file );
		}
		return $sum;
	}
}
