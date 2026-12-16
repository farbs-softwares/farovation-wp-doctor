<?php
/**
 * Remote command client: calls a site's fwd/v1/remote endpoints.
 *
 * @package Farovation_WpDoctor_Central
 */

namespace Farovation\WpDoctor\Central\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Sends HMAC-signed requests to a registered site so the central dashboard
 * can request a scan or apply/rollback a fix with explicit admin approval.
 */
final class RemoteClient {

	/**
	 * Invoke a command on a site.
	 *
	 * @param object             $site   Site row.
	 * @param string             $action scan|fix|rollback.
	 * @param int                $target Event/change id.
	 * @return array{ok:bool,http_code?:int,error?:string,body?:array<string,mixed>}
	 */
	public function call( $site, string $action, int $target = 0 ): array {
		$base  = untrailingslashit( (string) $site->site_url );
		$route = '/fwd/v1/remote/' . $action;
		if ( 0 !== $target ) {
			$route .= '/' . (int) $target;
		}

		$ts    = (string) time();
		$nonce = bin2hex( random_bytes( 12 ) );
		// Sign the REST route exactly as WP_REST_Request::get_route() returns it
		// (no /wp-json prefix), so the site can rebuild the same canonical string.
		$canonical = $route . '|' . $ts . '|' . $nonce;
		$sig   = hash_hmac( 'sha256', $canonical, (string) $site->api_key );

		$url = $base . '/wp-json' . $route;

		$response = wp_remote_post(
			$url,
			array(
				'timeout'  => 30,
				'blocking' => true,
				'headers'  => array(
					'X-FWD-Timestamp' => $ts,
					'X-FWD-Nonce'     => $nonce,
					'X-FWD-Signature' => $sig,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'error' => $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			return array(
				'ok'        => false,
				'http_code' => $code,
				'error'     => is_array( $body ) && isset( $body['message'] ) ? (string) $body['message'] : 'HTTP ' . $code,
				'body'      => is_array( $body ) ? $body : array(),
			);
		}

		return array(
			'ok'        => true,
			'http_code' => $code,
			'body'      => is_array( $body ) ? $body : array(),
		);
	}
}