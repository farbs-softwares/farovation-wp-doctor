<?php
/**
 * Diagnostics page template.
 *
 * @package Farovation_WpDoctor
 */

use Farovation\WpDoctor\Support\FixGuide;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings_array = get_option( 'fwd_settings', array() );
$settings_array = is_array( $settings_array ) ? $settings_array : array();
$c_mode         = isset( $settings_array['mode'] ) ? (string) $settings_array['mode'] : 'monitor';
$panel          = isset( $settings_array['control_panel'] ) ? (string) $settings_array['control_panel'] : 'other';
$hosting_env    = isset( $settings_array['hosting_env'] ) ? (string) $settings_array['hosting_env'] : 'shared';
$is_autofix     = 'autofix' === $c_mode;
$notice_type = isset( $_GET['preview'] ) ? sanitize_key( wp_unslash( $_GET['preview'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$notice_msg  = isset( $_GET['msg'] ) ? sanitize_text_field( wp_unslash( $_GET['msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$fixed_status = isset( $_GET['fixed'] ) ? sanitize_key( wp_unslash( $_GET['fixed'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$detail_id   = isset( $_GET['detail'] ) ? (int) wp_unslash( $_GET['detail'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$rescan_status  = isset( $_GET['rescan'] ) ? sanitize_key( wp_unslash( $_GET['rescan'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$rescan_persisted = isset( $_GET['persisted'] ) ? (int) wp_unslash( $_GET['persisted'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="wrap fwd-admin">
	<h1><?php esc_html_e( 'Diagnostics', 'farovation-wp-doctor' ); ?></h1>
	<p class="description">
		<?php esc_html_e( 'Each issue shows the remedy: who can fix it, the exact steps/commands, how to test, and how to roll back. When a safe fixer exists you can preview it (dry-run) or apply it directly.', 'farovation-wp-doctor' ); ?>
		<?php if ( ! $is_autofix ) : ?>
			<strong><?php esc_html_e( 'Current mode is not Auto Fix — medium/high-risk fixes need approval; apply from here only when appropriate.', 'farovation-wp-doctor' ); ?></strong>
		<?php endif; ?>
	</p>

	<?php if ( 'ok' === $fixed_status ) : ?>
		<div class="notice notice-success"><p><?php esc_html_e( 'Fix applied. See the Fixes page for the change record and rollback.', 'farovation-wp-doctor' ); ?></p></div>
	<?php elseif ( '' !== $fixed_status ) : ?>
		<div class="notice notice-warning"><p>
		<?php
		echo esc_html( sprintf(
			/* translators: %s: fix status. */
			__( 'Fix result: %s', 'farovation-wp-doctor' ),
			$fixed_status
		) );
		?>
		</p></div>
	<?php endif; ?>

	<?php if ( '' !== $notice_type ) : ?>
		<div class="notice notice-<?php echo 'ok' === $notice_type ? 'success' : 'info'; ?>">
			<p><strong><?php esc_html_e( 'Dry-run preview:', 'farovation-wp-doctor' ); ?></strong> <?php echo esc_html( $notice_msg ?: $notice_type ); ?></p>
		</div>
	<?php endif; ?>

		<?php if ( 'ok' === $rescan_status ) : ?>
			<div class="notice notice-success"><p>
			<?php
			echo esc_html( sprintf(
				/* translators: %s: number of findings. */
				__( 'Re-scan finished. %s new/updated finding(s) recorded — verify the table below.', 'farovation-wp-doctor' ),
				number_format_i18n( $rescan_persisted )
			) );
			?>
			</p></div>
		<?php elseif ( 'busy' === $rescan_status ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'A scan is already running — wait a moment and refresh.', 'farovation-wp-doctor' ); ?></p></div>
		<?php elseif ( 'error' === $rescan_status ) : ?>
			<div class="notice notice-error"><p><?php esc_html_e( 'Re-scan failed. Check the plugin log (wp-content/uploads/fwd/logs).', 'farovation-wp-doctor' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fwd-rescan-bar">
			<?php wp_nonce_field( 'fwd_rescan' ); ?>
			<input type="hidden" name="action" value="fwd_rescan" />
			<?php submit_button( __( 'Re-run scan now (verify fixes)', 'farovation-wp-doctor' ), 'secondary', 'submit', false ); ?>
			<span class="description"><?php esc_html_e( 'Re-checks everything right after a fix so you can confirm the issue cleared.', 'farovation-wp-doctor' ); ?></span>
		</form>

	<form method="get" class="fwd-filters">
		<input type="hidden" name="page" value="fwd-diagnostics" />
		<select name="severity">
			<option value=""><?php esc_html_e( 'All severities', 'farovation-wp-doctor' ); ?></option>
			<?php foreach ( \Farovation\WpDoctor\Support\Severity::all() as $sev ) : ?>
				<option value="<?php echo esc_attr( $sev ); ?>" <?php selected( $filters['severity'], $sev ); ?>><?php echo esc_html( $sev ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="status">
			<option value="open" <?php selected( $filters['status'], 'open' ); ?>><?php esc_html_e( 'Open', 'farovation-wp-doctor' ); ?></option>
			<option value="resolved" <?php selected( $filters['status'], 'resolved' ); ?>><?php esc_html_e( 'Resolved', 'farovation-wp-doctor' ); ?></option>
			<option value="" <?php selected( $filters['status'], '' ); ?>><?php esc_html_e( 'All', 'farovation-wp-doctor' ); ?></option>
		</select>
		<?php submit_button( __( 'Filter', 'farovation-wp-doctor' ), 'secondary', 'submit', false ); ?>
	</form>

	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'ID', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Severity', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Type', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Title', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Seen', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Hits', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Status', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Remedy', 'farovation-wp-doctor' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $events ) ) : ?>
				<tr><td colspan="8"><?php esc_html_e( 'No events match the filter.', 'farovation-wp-doctor' ); ?></td></tr>
			<?php endif; ?>
			<?php
			foreach ( $events as $event ) :
				$evidence = json_decode( (string) $event->evidence_json, true );
				$rec      = json_decode( (string) $event->recommendation_json, true );
				$rec      = is_array( $rec ) ? $rec : array();
				$fix_id   = isset( $rec['fix'] ) ? (string) $rec['fix'] : '';
				$has_fix  = '' !== $fix_id && $this->fixer->get( $fix_id );
				$guide_id = ! empty( $rec['guide'] ) ? (string) $rec['guide'] : $fix_id;
				$guide    = FixGuide::for( $guide_id, array_merge( (array) $evidence, array( 'event_id' => (int) $event->id ) ), $panel, $hosting_env );
			?>
				<tr id="fwd-<?php echo esc_attr( (string) $event->id ); ?>">
					<td><?php echo esc_html( (string) $event->id ); ?></td>
					<td><span class="fwd-badge fwd-sev-<?php echo esc_attr( $event->severity ); ?>"><?php echo esc_html( $event->severity ); ?></span></td>
					<td><code><?php echo esc_html( $event->event_type ); ?></code></td>
					<td><?php echo esc_html( $event->title ); ?>
					<?php
					if ( (int) $event->id === $detail_id ) :
?>
<span class="fwd-protected">↓</span><?php endif; ?></td>
					<td><?php echo esc_html( $event->last_seen_at ); ?></td>
					<td><?php echo esc_html( (string) $event->occurrence_count ); ?></td>
					<td><?php echo esc_html( $event->status ); ?></td>
					<td>
						<details class="fwd-remedy" <?php echo (int) $event->id === $detail_id ? 'open' : ''; ?>>
							<summary class="button-link">
								<?php $has_fix ? esc_html_e( 'Show remedy', 'farovation-wp-doctor' ) : esc_html_e( 'Show steps', 'farovation-wp-doctor' ); ?>
							</summary>
							<div class="fwd-remedy-box">
								<p><strong><?php esc_html_e( 'Who:', 'farovation-wp-doctor' ); ?></strong> <?php echo esc_html( (string) ( $guide['who'] ?? '' ) ); ?></p>

								<p><strong><?php esc_html_e( 'Steps:', 'farovation-wp-doctor' ); ?></strong></p>
								<ol>
									<?php foreach ( (array) ( $guide['steps'] ?? array() ) as $step ) : ?>
										<li><?php echo esc_html( (string) $step ); ?></li>
									<?php endforeach; ?>
								</ol>

								<?php if ( ! empty( $guide['commands'] ) ) : ?>
									<p><strong><?php esc_html_e( 'Commands (run with the right access):', 'farovation-wp-doctor' ); ?></strong></p>
									<pre><code><?php echo esc_html( implode( "\n", (array) $guide['commands'] ) ); ?></code></pre>
								<?php endif; ?>

								<?php if ( ! empty( $evidence ) ) : ?>
									<p><strong><?php esc_html_e( 'Evidence:', 'farovation-wp-doctor' ); ?></strong>
										<?php
										foreach ( $evidence as $k => $v ) :
											if ( in_array( $k, array( 'ip_hash', 'user_agent_hash' ), true ) ) {
												continue;
											}
											echo esc_html( ucwords( str_replace( array( '_', '-' ), ' ', (string) $k ) ) ) . ': <code>' . esc_html( wp_json_encode( $v ) ) . '</code> ';
										endforeach;
										?>
									</p>
								<?php endif; ?>

								<?php if ( ! empty( $rec['action'] ) ) : ?>
									<p><strong><?php esc_html_e( 'Recommended action:', 'farovation-wp-doctor' ); ?></strong> <?php echo esc_html( (string) $rec['action'] ); ?></p>
								<?php endif; ?>

								<p><strong><?php esc_html_e( 'Risk:', 'farovation-wp-doctor' ); ?></strong> <?php echo esc_html( (string) ( $guide['risk'] ?? $rec['risk'] ?? 'low' ) ); ?>
								&nbsp;·&nbsp;<strong><?php esc_html_e( 'Rollback:', 'farovation-wp-doctor' ); ?></strong> <?php echo esc_html( (string) ( $guide['rollback'] ?? '-' ) ); ?></p>

								<?php if ( $has_fix ) : ?>
									<div class="fwd-fix-actions">
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
											<?php wp_nonce_field( 'fwd_dryrun_' . (int) $event->id ); ?>
											<input type="hidden" name="action" value="fwd_dryrun" />
											<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>" />
											<input type="hidden" name="fix_id" value="<?php echo esc_attr( $fix_id ); ?>" />
											<?php submit_button( __( 'Preview (dry-run)', 'farovation-wp-doctor' ), 'secondary small', 'submit', false ); ?>
										</form>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Apply this fix to the site now?', 'farovation-wp-doctor' ) ); ?>')">
											<?php wp_nonce_field( 'fwd_fix_' . (int) $event->id ); ?>
											<input type="hidden" name="action" value="fwd_fix" />
											<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>" />
											<input type="hidden" name="fix_id" value="<?php echo esc_attr( $fix_id ); ?>" />
											<?php submit_button( __( 'Apply fix', 'farovation-wp-doctor' ), 'primary small', 'submit', false ); ?>
										</form>
									</div>
								<?php else : ?>
									<p class="description"><?php esc_html_e( 'No automatic fixer for this problem — follow the steps or contact the responsible owner.', 'farovation-wp-doctor' ); ?></p>
								<?php endif; ?>
							</div>
						</details>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
