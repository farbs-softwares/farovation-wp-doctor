<?php
/**
 * HMAC signature verifier for incoming site reports.
 *
 * @package Farovation_WpDoctor_Central
 */

namespace Farovation\WpDoctor\Central\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Verifies HMAC-SHA256 signatures, timestamp freshness and nonce uniqueness
 * for reports coming from registered sites.
 */
final class Verifier {

	const TIME_TOLERANCE = 300; // 5 minutes.

	/**
	 * Verify a report request.
	 *
	 * @param string             $site_id  Site id.
	 * @param string             $api_key  Shared key.
	 * @param array<string,mixed> $payload  Payload as parsed JSON.
	 * @param string             $ts       Header timestamp.
	 * @param string             $nonce    Header nonce.
	 * @param string             $sig      Header signature.
	 * @return true|\WP_Error
	 */
	public function verify( string $site_id, string $api_key, array $payload, string $ts, string $nonce, string $sig ) {
		if ( '' === $api_key ) {
			return new \WP_Error( 'no_key', __( 'Site has no API key.', 'farovation-wp-doctor-central' ), array( 'status' => 403 ) );
		}

		// Timestamp freshness.
		if ( '' === $ts || abs( (int) $ts - time() ) > self::TIME_TOLERANCE ) {
			return new \WP_Error( 'stale', __( 'Timestamp out of window.', 'farovation-wp-doctor-central' ), array( 'status' => 401 ) );
		}

		// Nonce replay guard.
		$replay_key = 'fwd_central_replay_' . md5( $site_id . '|' . $nonce );
		if ( get_transient( $replay_key ) ) {
			return new \WP_Error( 'replay', __( 'Nonce already used.', 'farovation-wp-doctor-central' ), array( 'status' => 401 ) );
		}

		// Signature over canonical JSON + timestamp + nonce.
		$body = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES );
		$expected = hash_hmac( 'sha256', (string) $body . '|' . $payload['generated_at'] . '|' . $payload['nonce'], $api_key );

		if ( ! hash_equals( $expected, $sig ) ) {
			return new \WP_Error( 'bad_signature', __( 'Invalid signature.', 'farovation-wp-doctor-central' ), array( 'status' => 401 ) );
		}

		set_transient( $replay_key, 1, 10 * MINUTE_IN_SECONDS );

		return true;
	}
}