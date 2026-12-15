<?php
/**
 * Safe hashing helpers for privacy-sensitive data (IP, user agents).
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Support;

/**
 * One-way, salted hashing helpers. Raw IPs and user agents are never persisted
 * or emailed; only these hashes are stored.
 */
final class Hashing {

	/**
	 * Short hash suitable for identifying the same client across requests
	 * without exposing the raw value. Uses HMAC-SHA256 truncated to 16 hex.
	 *
	 * @param string $value Raw value (IP, UA, email, etc.).
	 * @return string
	 */
	public static function hash_id( string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		$secret = (string) wp_salt( 'auth' );
		return substr( hash_hmac( 'sha256', $value, $secret ), 0, 16 );
	}

	/**
	 * Hash an email address for lookups without decrypting it.
	 *
	 * @param string $email Raw email.
	 * @return string
	 */
	public static function email_hash( string $email ): string {
		return self::hash_id( strtolower( trim( $email ) ) );
	}
}
