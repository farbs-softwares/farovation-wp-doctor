<?php
/**
 * Central daily aggregate email.
 *
 * @package Farovation_WpDoctor_Central
 */

namespace Farovation\WpDoctor\Central\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Sends one digest email summarizing every registered site.
 */
final class Aggregator {

	/**
	 * Send the aggregate.
	 *
	 * @return bool
	 */
	public function send_daily(): bool {
		$to = (string) get_option( 'fwd_central_email_to', get_option( 'admin_email' ) );
		if ( '' === $to || ! is_email( $to ) ) {
			return false;
		}

		$sites = ( new \Farovation\WpDoctor\Central\Database\SiteRepository() )->all( true );
		if ( empty( $sites ) ) {
			return false;
		}

		$rows = array();
		$crit = 0;
		foreach ( $sites as $s ) {
			$payload = json_decode( (string) $s->last_payload, true );
			$open    = is_array( $payload ) && isset( $payload['open_events'] ) ? $payload['open_events'] : array();
			$crit   += (int) ( $open['critical'] ?? 0 );
			$rows[]  = array(
				'site'    => $s->label ?: $s->site_url,
				'health'  => (int) $s->last_health,
				'critical' => (int) ( $open['critical'] ?? 0 ),
				'high'    => (int) ( $open['high'] ?? 0 ),
				'seen'    => (string) $s->last_seen_at,
			);
		}

		$subject = sprintf(
			/* translators: 1: count of sites, 2: critical total. */
			__( '[WP Doctor Central] %1$s sites, %2$s critical open issues', 'farovation-wp-doctor-central' ),
			count( $sites ),
			$crit
		);

		$lines = array( __( 'Daily status of managed sites:', 'farovation-wp-doctor-central' ) . "\n" );
		foreach ( $rows as $r ) {
			$lines[] = sprintf(
				'- %s — health %d/100, critical %d, high %d (last seen %s)',
				$r['site'],
				$r['health'],
				$r['critical'],
				$r['high'],
				$r['seen']
			);
		}
		$lines[] = "\n" . admin_url( 'admin.php?page=fwd-central' );

		return wp_mail( $to, $subject, implode( "\n", $lines ) );
	}
}