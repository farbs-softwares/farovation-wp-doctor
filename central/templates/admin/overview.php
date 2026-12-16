<?php
/**
 * Overview template.
 *
 * @package Farovation_WpDoctor_Central
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1><?php esc_html_e( 'WP Doctor Central — Overview', 'farovation-wp-doctor-central' ); ?></h1>
	<div class="fwd-c-stats" style="display:flex;gap:16px;margin:12px 0">
		<div style="flex:1;background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:14px 16px">
			<strong style="font-size:28px"><?php echo esc_html( (string) count( $sites ) ); ?></strong>
			<div><?php esc_html_e( 'Active sites', 'farovation-wp-doctor-central' ); ?></div>
		</div>
		<div style="flex:1;background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:14px 16px">
			<strong style="font-size:28px;color:#008a20"><?php echo esc_html( (string) $healthy ); ?></strong>
			<div><?php esc_html_e( 'Healthy (score ≥ 85)', 'farovation-wp-doctor-central' ); ?></div>
		</div>
		<div style="flex:1;background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:14px 16px">
			<strong style="font-size:28px;color:#d63638"><?php echo esc_html( (string) $needy ); ?></strong>
			<div><?php esc_html_e( 'Needs attention', 'farovation-wp-doctor-central' ); ?></div>
		</div>
	</div>

	<h2><?php esc_html_e( 'Status board', 'farovation-wp-doctor-central' ); ?></h2>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Site', 'farovation-wp-doctor-central' ); ?></th>
				<th><?php esc_html_e( 'Health', 'farovation-wp-doctor-central' ); ?></th>
				<th><?php esc_html_e( 'Last seen', 'farovation-wp-doctor-central' ); ?></th>
				<th><?php esc_html_e( 'Detail', 'farovation-wp-doctor-central' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $sites as $s ) : ?>
				<tr>
					<td><strong><?php echo esc_html( $s->label ?: $s->site_url ); ?></strong><br />
						<code><?php echo esc_html( $s->site_url ); ?></code></td>
					<td>
						<span style="color:<?php echo (int) $s->last_health >= 85 ? '#008a20' : '#d63638'; ?>">
							<?php echo esc_html( (string) $s->last_health ); ?>/100
						</span>
					</td>
					<td><?php echo esc_html( (string) $s->last_seen_at ); ?></td>
					<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=fwd-central-site&id=' . (int) $s->id ) ); ?>"><?php esc_html_e( 'Open', 'farovation-wp-doctor-central' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( empty( $sites ) ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No active sites yet. Add one under Sites → wcpe', 'farovation-wp-doctor-central' ); ?></td></tr>
			<?php endif; ?>
		</tbody>
	</table>
</div>