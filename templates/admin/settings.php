<?php
/**
 * Settings page template.
 *
 * @package Farovation_WpDoctor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$selected_severities = (array) ( $current['email_severity'] ?? array( 'critical', 'high' ) );
$excluded            = (array) ( $current['bot_exclude_paths'] ?? array() );
$central_test        = isset( $central_test ) && is_array( $central_test ) ? $central_test : null;
$central_last        = \Farovation\WpDoctor\Integrations\CentralReporter::last_result();
$central_shown       = $central_test ? $central_test : $central_last;
$central_log         = \Farovation\WpDoctor\Logging\Logger::log_dir() . '/current.log';
?>
<div class="wrap fwd-admin">
	<h1><?php esc_html_e( 'Settings', 'farovation-wp-doctor' ); ?></h1>

	<form method="post" action="">
		<?php wp_nonce_field( 'fwd_settings_save' ); ?>

		<h2><?php esc_html_e( 'Operation mode', 'farovation-wp-doctor' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="fwd-mode"><?php esc_html_e( 'Mode', 'farovation-wp-doctor' ); ?></label></th>
				<td>
					<select name="mode" id="fwd-mode">
						<option value="monitor" <?php selected( $current['mode'] ?? 'monitor', 'monitor' ); ?>><?php esc_html_e( 'Monitor — detection only', 'farovation-wp-doctor' ); ?></option>
						<option value="recommend" <?php selected( $current['mode'] ?? '', 'recommend' ); ?>><?php esc_html_e( 'Recommend', 'farovation-wp-doctor' ); ?></option>
						<option value="autofix" <?php selected( $current['mode'] ?? '', 'autofix' ); ?>><?php esc_html_e( 'Auto Fix', 'farovation-wp-doctor' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Auto Fix only applies the low-risk rules listed in the documentation.', 'farovation-wp-doctor' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-panel"><?php esc_html_e( 'Hosting control panel', 'farovation-wp-doctor' ); ?></label></th>
				<td>
					<select name="control_panel" id="fwd-panel">
						<option value="cpanel" <?php selected( $current['control_panel'] ?? 'other', 'cpanel' ); ?>><?php esc_html_e( 'cPanel', 'farovation-wp-doctor' ); ?></option>
						<option value="directadmin" <?php selected( $current['control_panel'] ?? '', 'directadmin' ); ?>><?php esc_html_e( 'DirectAdmin', 'farovation-wp-doctor' ); ?></option>
						<option value="other" <?php selected( $current['control_panel'] ?? 'other', 'other' ); ?>><?php esc_html_e( 'Other / unknown / shell access', 'farovation-wp-doctor' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Remedy instructions on the Diagnostics page adapt to the menus of your control panel.', 'farovation-wp-doctor' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-env"><?php esc_html_e( 'Hosting tier', 'farovation-wp-doctor' ); ?></label></th>
				<td>
					<select name="hosting_env" id="fwd-env">
						<option value="shared" <?php selected( $current['hosting_env'] ?? 'shared', 'shared' ); ?>><?php esc_html_e( 'Shared hosting (no shell/root — contact host for server-level changes)', 'farovation-wp-doctor' ); ?></option>
						<option value="vps" <?php selected( $current['hosting_env'] ?? '', 'vps' ); ?>><?php esc_html_e( 'VPS / dedicated (shell or root available)', 'farovation-wp-doctor' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'On shared hosting, server-level remedies show a "contact your host" step instead of shell commands.', 'farovation-wp-doctor' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Low-risk auto-fix', 'farovation-wp-doctor' ); ?></th>
				<td>
					<label><input type="checkbox" name="auto_fix_low_risk" value="1" <?php checked( ! empty( $current['auto_fix_low_risk'] ) ); ?> /> <?php esc_html_e( 'Enable automatic low-risk fixes', 'farovation-wp-doctor' ); ?></label>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Email', 'farovation-wp-doctor' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Email enabled', 'farovation-wp-doctor' ); ?></th>
				<td><label><input type="checkbox" name="email_enabled" value="1" <?php checked( ! empty( $current['email_enabled'] ) ); ?> /> <?php esc_html_e( 'Send alerts and reports', 'farovation-wp-doctor' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-email-to"><?php esc_html_e( 'Primary recipient', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="text" name="email_to" id="fwd-email-to" class="regular-text" value="<?php echo esc_attr( (string) ( $current['email_to'] ?? '' ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-email-bcc"><?php esc_html_e( 'Backup recipient (BCC)', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="text" name="email_bcc" id="fwd-email-bcc" class="regular-text" value="<?php echo esc_attr( (string) ( $current['email_bcc'] ?? '' ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-email-from"><?php esc_html_e( 'From address', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="text" name="email_from" id="fwd-email-from" class="regular-text" value="<?php echo esc_attr( (string) ( $current['email_from'] ?? '' ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-email-from-name"><?php esc_html_e( 'From name', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="text" name="email_from_name" id="fwd-email-from-name" class="regular-text" value="<?php echo esc_attr( (string) ( $current['email_from_name'] ?? '' ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Immediate alert severities', 'farovation-wp-doctor' ); ?></th>
				<td>
					<?php foreach ( \Farovation\WpDoctor\Support\Severity::all() as $sev ) : ?>
						<label style="display:inline-block;margin-right:14px">
							<input type="checkbox" name="email_severity[]" value="<?php echo esc_attr( $sev ); ?>" <?php checked( in_array( $sev, $selected_severities, true ) ); ?> />
							<?php echo esc_html( $sev ); ?>
						</label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-silence"><?php esc_html_e( 'Silence window (minutes)', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="number" name="email_silence_minutes" id="fwd-silence" min="5" value="<?php echo esc_attr( (string) ( $current['email_silence_minutes'] ?? 30 ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-maxmail"><?php esc_html_e( 'Max emails per day', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="number" name="email_max_per_day" id="fwd-maxmail" min="1" value="<?php echo esc_attr( (string) ( $current['email_max_per_day'] ?? 20 ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Reports', 'farovation-wp-doctor' ); ?></th>
				<td>
					<label><input type="checkbox" name="email_daily_report" value="1" <?php checked( ! empty( $current['email_daily_report'] ) ); ?> /> <?php esc_html_e( 'Daily health report', 'farovation-wp-doctor' ); ?></label><br />
					<label><input type="checkbox" name="email_weekly_report" value="1" <?php checked( ! empty( $current['email_weekly_report'] ) ); ?> /> <?php esc_html_e( 'Weekly report', 'farovation-wp-doctor' ); ?></label>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Monitoring', 'farovation-wp-doctor' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="fwd-sampling"><?php esc_html_e( 'Sampling rate (%)', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="number" name="sampling_rate" id="fwd-sampling" min="0" max="100" step="1" value="<?php echo esc_attr( (string) ( $current['sampling_rate'] ?? 1 ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Percent of front-end requests sampled. Slow and REST requests are always captured.', 'farovation-wp-doctor' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-slow"><?php esc_html_e( 'Slow threshold (ms)', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="number" name="slow_request_ms" id="fwd-slow" min="200" value="<?php echo esc_attr( (string) ( $current['slow_request_ms'] ?? 1500 ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Monitor wp-admin', 'farovation-wp-doctor' ); ?></th>
				<td><label><input type="checkbox" name="monitor_admin" value="1" <?php checked( ! empty( $current['monitor_admin'] ) ); ?> /> <?php esc_html_e( 'Sample admin requests (logged-in admins only)', 'farovation-wp-doctor' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-mret"><?php esc_html_e( 'Metric retention (days)', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="number" name="metrics_retention_days" id="fwd-mret" min="1" value="<?php echo esc_attr( (string) ( $current['metrics_retention_days'] ?? 1 ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-eret"><?php esc_html_e( 'Event retention (days)', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="number" name="events_retention_days" id="fwd-eret" min="7" value="<?php echo esc_attr( (string) ( $current['events_retention_days'] ?? 90 ) ); ?>" /></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Bot & crawl detection', 'farovation-wp-doctor' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Detect bots', 'farovation-wp-doctor' ); ?></th>
				<td><label><input type="checkbox" name="bot_detection_enabled" value="1" <?php checked( ! empty( $current['bot_detection_enabled'] ) ); ?> /> <?php esc_html_e( 'Enable behavior-based bot detection', 'farovation-wp-doctor' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-rpm"><?php esc_html_e( 'Velocity threshold (req/min)', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="number" name="bot_threshold_rpm" id="fwd-rpm" min="5" value="<?php echo esc_attr( (string) ( $current['bot_threshold_rpm'] ?? 60 ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Excluded paths', 'farovation-wp-doctor' ); ?></th>
				<td>
					<textarea name="bot_exclude_paths" rows="5" class="large-text" placeholder="<?php esc_attr_e( 'One path per line', 'farovation-wp-doctor' ); ?>"><?php echo esc_textarea( implode( "\n", $excluded ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'These partner routes (Torob, Emalls, payments) are never blocked.', 'farovation-wp-doctor' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Service protection', 'farovation-wp-doctor' ); ?></th>
				<td>
					<label><input type="checkbox" name="protect_torob" value="1" <?php checked( ! empty( $current['protect_torob'] ) ); ?> /> <?php esc_html_e( 'Protect Torob API routes', 'farovation-wp-doctor' ); ?></label><br />
					<label><input type="checkbox" name="protect_emalls" value="1" <?php checked( ! empty( $current['protect_emalls'] ) ); ?> /> <?php esc_html_e( 'Protect Emalls API routes', 'farovation-wp-doctor' ); ?></label>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Central reporting (optional)', 'farovation-wp-doctor' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable', 'farovation-wp-doctor' ); ?></th>
				<td><label><input type="checkbox" name="central_enabled" value="1" <?php checked( ! empty( $current['central_enabled'] ) ); ?> /> <?php esc_html_e( 'Send signed reports to a central install', 'farovation-wp-doctor' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-central-url"><?php esc_html_e( 'Central URL', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="url" name="central_url" id="fwd-central-url" class="regular-text code" value="<?php echo esc_attr( (string) ( $current['central_url'] ?? '' ) ); ?>" placeholder="https://doctor.example.com" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-central-site"><?php esc_html_e( 'Site id', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="text" name="central_site_id" id="fwd-central-site" class="regular-text" value="<?php echo esc_attr( (string) ( $current['central_site_id'] ?? '' ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-central-key"><?php esc_html_e( 'Shared site key', 'farovation-wp-doctor' ); ?></label></th>
				<td>
					<input type="password" name="central_site_key" id="fwd-central-key" class="regular-text code" value="<?php echo esc_attr( (string) ( $current['central_site_key'] ?? '' ) ); ?>" autocomplete="off" />
					<p class="description"><?php esc_html_e( 'Copy this key from the central dashboard (Site → Edit → API key). It signs reports and authenticates remote commands; never email it.', 'farovation-wp-doctor' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Allow remote actions', 'farovation-wp-doctor' ); ?></th>
				<td>
					<label><input type="checkbox" name="central_remote_actions" value="1" <?php checked( ! empty( $current['central_remote_actions'] ) ); ?> /> <?php esc_html_e( 'Let the central dashboard request scans / apply fixes / roll back (each command is signed and shows in this site’s Fixes history).', 'farovation-wp-doctor' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Connection test', 'farovation-wp-doctor' ); ?></th>
				<td>
					<p>
						<button type="submit" name="fwd_central_test" value="1" class="button button-secondary"><?php esc_html_e( 'Save & test connection now', 'farovation-wp-doctor' ); ?></button>
					</p>
					<p class="description"><?php esc_html_e( 'Sends a real signed report to the central install and shows the exact HTTP result here. Every attempt is written to the plugin log.', 'farovation-wp-doctor' ); ?></p>

					<?php if ( $central_test ) : ?>
						<?php if ( ! empty( $central_test['ok'] ) ) : ?>
							<div class="notice notice-success inline" style="margin:8px 0"><p>
								<strong><?php echo esc_html( sprintf( /* translators: %d: HTTP status code returned by the central install. */ __( 'Connection OK — the central install accepted the report (HTTP %d).', 'farovation-wp-doctor' ), (int) ( $central_test['http_code'] ?? 200 ) ) ); ?></strong>
							</p></div>
						<?php else : ?>
							<div class="notice notice-error inline" style="margin:8px 0"><p>
								<strong><?php esc_html_e( 'Connection FAILED.', 'farovation-wp-doctor' ); ?></strong>
							</p></div>
						<?php endif; ?>
					<?php endif; ?>

					<?php if ( is_array( $central_shown ) && ! empty( $central_shown ) ) : ?>
						<table class="widefat striped" style="max-width:900px;margin:8px 0">
							<tbody>
								<tr><th style="width:180px"><?php esc_html_e( 'Last attempt', 'farovation-wp-doctor' ); ?></th><td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) ( $central_shown['time'] ?? 0 ) ) ); ?></td></tr>
								<tr><th><?php esc_html_e( 'Result', 'farovation-wp-doctor' ); ?></th><td>
									<?php if ( ! empty( $central_shown['ok'] ) ) : ?>
										<span style="color:#008a20;font-weight:600">OK</span>
									<?php else : ?>
										<span style="color:#d63638;font-weight:600">FAILED</span>
									<?php endif; ?>
								</td></tr>
								<tr><th><?php esc_html_e( 'Request URL', 'farovation-wp-doctor' ); ?></th><td><code><?php echo esc_html( (string) ( $central_shown['url'] ?? '-' ) ); ?></code></td></tr>
								<tr><th><?php esc_html_e( 'HTTP status', 'farovation-wp-doctor' ); ?></th><td><?php echo esc_html( (string) (int) ( $central_shown['http_code'] ?? 0 ) ); ?></td></tr>
								<?php if ( ! empty( $central_shown['error'] ) ) : ?>
									<tr><th><?php esc_html_e( 'Transport error', 'farovation-wp-doctor' ); ?></th><td><code><?php echo esc_html( (string) $central_shown['error'] ); ?></code></td></tr>
								<?php endif; ?>
								<?php if ( ! empty( $central_shown['body'] ) ) : ?>
									<tr><th><?php esc_html_e( 'Response body', 'farovation-wp-doctor' ); ?></th><td><code style="white-space:pre-wrap;word-break:break-word"><?php echo esc_html( (string) $central_shown['body'] ); ?></code></td></tr>
								<?php endif; ?>
								<tr><th><?php esc_html_e( 'Site id sent', 'farovation-wp-doctor' ); ?></th><td><code><?php echo esc_html( (string) ( $central_shown['site_id'] ?? '' ) ); ?></code></td></tr>
							</tbody>
						</table>

						<?php
						$central_hints = array();
						if ( empty( $central_shown['ok'] ) ) {
							$code = (int) ( $central_shown['http_code'] ?? 0 );
							$err  = (string) ( $central_shown['error'] ?? '' );
							$body = (string) ( $central_shown['body'] ?? '' );

							if ( in_array( $code, array( 301, 302, 307, 308 ), true ) ) {
								$central_hints[] = __( 'The Central URL answers with a redirect. Use the final address (for example https://wp.farboyar.ir without an extra path) as the Central URL and save.', 'farovation-wp-doctor' );
							} elseif ( 401 === $code || 403 === $code ) {
								$central_hints[] = __( 'Authentication failed: the Shared site key here must be identical to the API key shown for this site in the central dashboard. Also make sure the Site id is the same as registered there.', 'farovation-wp-doctor' );
							} elseif ( 404 === $code ) {
								$central_hints[] = __( 'Not found: either this Site id is not registered on the central dashboard, or the central WordPress cannot serve /wp-json/ (permalink structure / security plugin). Compare the Site id with the central Sites list.', 'farovation-wp-doctor' );
							} elseif ( 400 === $code ) {
								$central_hints[] = __( 'The central install received the request but rejected its format. Update the central plugin to the latest version.', 'farovation-wp-doctor' );
							} elseif ( $code >= 500 ) {
								$central_hints[] = __( 'The central site returned a server error — check its PHP error log and that the central plugin is active.', 'farovation-wp-doctor' );
							} elseif ( '' !== $err ) {
								$central_hints[] = __( 'No HTTP response from the central URL: check the URL, DNS, firewall, SSL certificate, or that outbound HTTP requests from this server are allowed.', 'farovation-wp-doctor' );
							}
							if ( false !== stripos( $body, 'unknown_site' ) ) {
								$central_hints[] = __( 'Central answered unknown_site: add the site in the central dashboard with this exact Site id and copy its generated API key into Shared site key here.', 'farovation-wp-doctor' );
							}
							if ( false !== stripos( $body, 'bad_signature' ) ) {
								$central_hints[] = __( 'Central answered bad_signature: the Shared site key here does not match the API key of this site on the central dashboard (or the key field was empty). Re-copy the key from Site → API key.', 'farovation-wp-doctor' );
							}
							if ( false !== stripos( $body, 'stale' ) ) {
								$central_hints[] = __( 'Central answered stale: the clock of this server differs from the central server by more than 5 minutes.', 'farovation-wp-doctor' );
							}
							if ( false !== stripos( $body, 'rest_no_route' ) || false !== stripos( $body, 'rest_cannot' ) ) {
								$central_hints[] = __( 'The central site did not resolve the REST route: make sure the central plugin is active on the URL you entered and that its permalinks are not plain, or that no security plugin blocks /wp-json/.', 'farovation-wp-doctor' );
							}
						}
						?>
						<?php if ( ! empty( $central_hints ) ) : ?>
							<div style="max-width:900px;margin:8px 0;padding:10px 12px;background:#fff8e5;border-left:4px solid #dba617">
								<strong><?php esc_html_e( 'What to check:', 'farovation-wp-doctor' ); ?></strong>
								<ul style="margin:6px 0 0 18px;list-style:disc">
									<?php foreach ( $central_hints as $hint ) : ?>
										<li><?php echo esc_html( $hint ); ?></li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'No report has been attempted yet.', 'farovation-wp-doctor' ); ?></p>
					<?php endif; ?>

					<p class="description">
						<?php esc_html_e( 'Diagnostic log file:', 'farovation-wp-doctor' ); ?>
						<code><?php echo esc_html( $central_log ); ?></code>
						<?php esc_html_e( '— look for lines containing "Central report".', 'farovation-wp-doctor' ); ?>
					</p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Server agent', 'farovation-wp-doctor' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Agent enabled', 'farovation-wp-doctor' ); ?></th>
				<td><label><input type="checkbox" name="server_agent_enabled" value="1" <?php checked( ! empty( $current['server_agent_enabled'] ) ); ?> /> <?php esc_html_e( 'Use the restricted server agent for OS-level data', 'farovation-wp-doctor' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="fwd-agent-path"><?php esc_html_e( 'Agent binary path', 'farovation-wp-doctor' ); ?></label></th>
				<td><input type="text" name="server_agent_path" id="fwd-agent-path" class="regular-text code" value="<?php echo esc_attr( (string) ( $current['server_agent_path'] ?? '' ) ); ?>" placeholder="/usr/local/farovation-wp-doctor/agent" /></td>
			</tr>
		</table>

		<?php if ( '' !== $last_test ) : ?>
			<p class="description">
			<?php
			echo esc_html( sprintf(
				/* translators: %s: last test time. */
				__( 'Last test email sent at %s.', 'farovation-wp-doctor' ),
				$last_test
			) );
			?>
			</p>
		<?php endif; ?>

		<?php submit_button( __( 'Save settings', 'farovation-wp-doctor' ), 'primary', 'fwd_settings_save' ); ?>
	</form>
</div>