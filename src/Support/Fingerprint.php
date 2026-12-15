<?php
/**
 * Fingerprint generation for de-duplicating events.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Support;

/**
 * Builds stable event fingerprints so the same problem received on repeated
 * scans coalesces into a single event row.
 */
final class Fingerprint {

	/**
	 * Compute a sha256 fingerprint from a type and key parts.
	 * Parts are normalized (whitespace trimmed) and joined.
	 *
	 * @param string       $type  Event type, e.g. "health/php_debug".
	 * @param array<mixed> $parts Key parts that identify this event.
	 * @return string
	 */
	public static function make( string $type, array $parts ): string {
		$normalized = array();
		foreach ( $parts as $part ) {
			$normalized[] = is_scalar( $part ) ? trim( (string) $part ) : wp_json_encode( $part );
		}
		return hash( 'sha256', $type . '|' . implode( '|', $normalized ) );
	}

	/**
	 * Stable etag/hash of a file's contents.
	 *
	 * @param string $path Absolute path.
	 * @return string Empty string when file is not readable.
	 */
	public static function file_hash( string $path ): string {
		if ( ! is_readable( $path ) ) {
			return '';
		}
		return hash_file( 'sha256', $path ) ?: '';
	}
}
