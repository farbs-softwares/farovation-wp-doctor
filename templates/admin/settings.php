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
					<?php foreach ( \Farovation\WpDoctor\Support\Severity::all() as $s ) : ?>
						<label style="display:inline-block;margin-right:14px">
							<input type="checkbox" name="email_severity[]" value="<?php echo esc_attr( $s ); ?>" <?php checked( in_array( $s, $selected_severities, true ) ); ?> />
							<?php echo esc_html( $s ); ?>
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
			<p class="description"><?php echo esc_html( sprintf(
				/* translators: %s: last test time. */
				__( 'Last test email sent at %s.', 'farovation-wp-doctor' ),
				$last_test
			) ); ?></p>
		<?php endif; ?>

		<?php submit_button( __( 'Save settings', 'farovation-wp-doctor' ), 'primary', 'fwd_settings_save' ); ?>
	</form>
</div>