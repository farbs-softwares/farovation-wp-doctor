<?php
/**
 * Email content renderer using a simple text/HTML hybrid template.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the fields required by the spec (severity, site, evidence, impact,
 * cause, route, risk, action, auto-fix status, rollback ref, next check)
 * into focused, skimmable emails. All output is escaped for HTML.
 */
final class Renderer {

	/**
	 * Render a single alert email.
	 *
	 * @param array<string,mixed> $data Alert data.
	 * @return array{subject:string,html:string,text:string}
	 */
	public function alert( array $data ): array {
		$severity = strtoupper( (string) ( $data['severity'] ?? 'medium' ) );
		$site     = (string) ( $data['site'] ?? parse_url( home_url(), PHP_URL_HOST ) );

		$subject = sprintf(
			'[%s][%s] %s',
			$severity,
			$site,
			(string) ( $data['title'] ?? __( 'Warning', 'farovation-wp-doctor' ) )
		);

		$rows = array(
			/* translators: label. */
			__( 'Severity', 'farovation-wp-doctor' )          => $severity,
			__( 'Site', 'farovation-wp-doctor' )              => esc_html( $site ),
			__( 'Detected at', 'farovation-wp-doctor' )       => esc_html( (string) ( $data['detected_at'] ?? '' ) ),
			__( 'Current impact', 'farovation-wp-doctor' )    => esc_html( (string) ( $data['impact'] ?? '' ) ),
			__( 'Latest evidence', 'farovation-wp-doctor' )   => $this->evidence_block( (array) ( $data['evidence'] ?? array() ) ),
			__( 'Likely cause', 'farovation-wp-doctor' )      => esc_html( (string) ( $data['cause'] ?? '' ) ),
			__( 'Affected route', 'farovation-wp-doctor' )    => esc_html( (string) ( $data['route'] ?? '-' ) ),
			__( 'Business risk', 'farovation-wp-doctor' )     => esc_html( (string) ( $data['risk'] ?? '' ) ),
			__( 'Recommended action', 'farovation-wp-doctor' ) => $this->action_block( (string) ( $data['action'] ?? '' ) ),
			__( 'Auto-fix status', 'farovation-wp-doctor' )   => esc_html( (string) ( $data['fix_status'] ?? '' ) ),
			__( 'Rollback reference', 'farovation-wp-doctor' ) => esc_html( (string) ( $data['rollback'] ?? '-' ) ),
			__( 'Next check time', 'farovation-wp-doctor' )   => esc_html( (string) ( $data['next_check'] ?? '' ) ),
		);

		$html  = $this->html_table( $rows );
		$text  = $this->text_rows( $rows );

		return array(
			'subject' => $subject,
			'html'    => $html,
			'text'    => $text,
		);
	}

	/**
	 * Render the daily digest report.
	 *
	 * @param array<string,mixed> $sections Key/value lines.
	 * @param string              $site     Site host.
	 * @return array{subject:string,html:string,text:string}
	 */
	public function daily( array $sections, string $site = '' ): array {
		$site = $site ?: (string) parse_url( home_url(), PHP_URL_HOST );
		$subject = sprintf(
			/* translators: %s: date. */
			__( '[DAILY][%s] Farovation WP Doctor health report', 'farovation-wp-doctor' ),
			gmdate( get_option( 'date_format' ) )
		);

		$rows = array();
		foreach ( $sections as $label => $value ) {
			$rows[ $label ] = is_array( $value ) ? $this->evidence_block( $value ) : esc_html( (string) $value );
		}

		return array(
			'subject' => $subject,
			'html'    => $this->html_table( $rows, $site ),
			'text'    => $this->text_rows( $rows ),
		);
	}

	/**
	 * Test email body.
	 *
	 * @return array{subject:string,html:string,text:string}
	 */
	public function test(): array {
		$site = (string) parse_url( home_url(), PHP_URL_HOST );
		$subject = sprintf(
			/* translators: %s: site. */
			__( '[TEST] Farovation WP Doctor test email for %s', 'farovation-wp-doctor' ),
			$site
		);
		return array(
			'subject' => $subject,
			'html'    => '<p>' . esc_html__( 'This is a test email from Farovation WP Doctor. If you can read this, delivery works.', 'farovation-wp-doctor' ) . '</p>',
			'text'    => __( 'This is a test email from Farovation WP Doctor. If you can read this, delivery works.', 'farovation-wp-doctor' ),
		);
	}

	/**
	 * Evidence list rendering.
	 *
	 * @param array<mixed> $evidence Evidence.
	 * @return string
	 */
	private function evidence_block( array $evidence ): string {
		if ( empty( $evidence ) ) {
			return '-';
		}
		$lines = array();
		foreach ( $evidence as $key => $value ) {
			$label  = ucwords( str_replace( array( '_', '-' ), ' ', (string) $key ) );
			$shown  = is_scalar( $value ) ? $value : wp_json_encode( $value );
			$lines[] = '<li><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( (string) $shown ) . '</li>';
		}
		return '<ul>' . implode( '', $lines ) . '</ul>';
	}

	/**
	 * Recommended action block.
	 *
	 * @param string $action Action text.
	 * @return string
	 */
	private function action_block( string $action ): string {
		return '' === $action ? '-' : '<strong>' . esc_html( $action ) . '</strong>';
	}

	/**
	 * Render a simple table; safe rows only.
	 *
	 * @param array<string,string> $rows Rows.
	 * @param string               $site Site.
	 * @return string
	 */
	private function html_table( array $rows, string $site = '' ): string {
		$body = '';
		foreach ( $rows as $label => $value ) {
			$body .= '<tr><th align="left" style="padding:6px 12px;white-space:nowrap">' . esc_html( $label ) . '</th>'
				. '<td style="padding:6px 12px">' . wp_kses_post( $value ) . '</td></tr>';
		}
		$site_html = $site ? '<p style="color:#555">' . esc_html( $site ) . '</p>' : '';
		return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px">'
			. $site_html
			. '<table border="0" cellpadding="0" cellspacing="0">' . $body . '</table>'
			. '<p style="color:#999;font-size:12px">'
			. esc_html__( 'This email was generated automatically by Farovation WP Doctor. Do not reply.', 'farovation-wp-doctor' )
			. '</p></div>';
	}

	/**
	 * Plain-text rows.
	 *
	 * @param array<string,string> $rows Rows.
	 * @return string
	 */
	private function text_rows( array $rows ): string {
		$out = array();
		foreach ( $rows as $label => $value ) {
			$flat = (string) preg_replace( '/<[^>]+>/', '', $value );
			$out[] = $label . ': ' . html_entity_decode( $flat, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		return implode( "\n", $out );
	}
}
