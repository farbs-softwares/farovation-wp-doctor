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
				<th><?php esc_html_e( 'Open critical / high', 'farovation-wp-doctor-central' ); ?></th>
				<th><?php esc_html_e( 'Open issues', 'farovation-wp-doctor-central' ); ?></th>
				<th><?php esc_html_e( 'Last seen', 'farovation-wp-doctor-central' ); ?></th>
				<th><?php esc_html_e( 'Detail', 'farovation-wp-doctor-central' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $sites as $s ) :
				$payload = json_decode( (string) $s->last_payload, true );
				$payload = is_array( $payload ) ? $payload : array();
				$open    = isset( $payload['open_events'] ) && is_array( $payload['open_events'] ) ? $payload['open_events'] : array();
				$recent  = isset( $payload['recent_events'] ) && is_array( $payload['recent_events'] ) ? $payload['recent_events'] : array();
			?>
				<tr>
					<td><strong><?php echo esc_html( $s->label ?: $s->site_url ); ?></strong><br />
						<code><?php echo esc_html( $s->site_url ); ?></code></td>
					<td>
						<span style="color:<?php echo (int) $s->last_health >= 85 ? '#008a20' : '#d63638'; ?>">
							<?php echo esc_html( (string) $s->last_health ); ?>/100
						</span>
					</td>
					<td><?php echo esc_html( (int) ( $open['critical'] ?? 0 ) . ' / ' . (int) ( $open['high'] ?? 0 ) ); ?></td>
					<td>
						<?php echo esc_html( (string) (int) ( $open['total'] ?? 0 ) ); ?>
						<?php if ( ! empty( $recent ) ) : ?>
							<ul style="margin:4px 0 0 16px;list-style:disc">
								<?php foreach ( array_slice( $recent, 0, 3 ) as $ev ) : ?>
									<li>
										<code><?php echo esc_html( (string) ( $ev['severity'] ?? '' ) ); ?></code>
										<?php echo esc_html( (string) ( $ev['title'] ?? '' ) ); ?>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( (string) ( $s->last_seen_at ?: __( 'never', 'farovation-wp-doctor-central' ) ) ); ?></td>
					<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=fwd-central-site&id=' . (int) $s->id ) ); ?>"><?php esc_html_e( 'Open', 'farovation-wp-doctor-central' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( empty( $sites ) ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No active sites yet. Add one under WP Doctor → Sites.', 'farovation-wp-doctor-central' ); ?></td></tr>
			<?php endif; ?>
		</tbody>
	</table>
</div>