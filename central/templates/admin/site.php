<?php
/**
 * Site detail template with health history and remote actions.
 *
 * @package Farovation_WpDoctor_Central
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$payload = json_decode( (string) $site->last_payload, true );
$payload = is_array( $payload ) ? $payload : array();
$open    = isset( $payload['open_events'] ) && is_array( $payload['open_events'] ) ? $payload['open_events'] : array();
?>
<div class="wrap">
	<h1><?php echo esc_html( $site->label ?: $site->site_url ); ?></h1>
	<p><code><?php echo esc_html( $site->site_url ); ?></code> &nbsp;·&nbsp; <?php esc_html_e( 'Site id:', 'farovation-wp-doctor-central' ); ?> <code><?php echo esc_html( $site->site_id ); ?></code></p>
	<p><strong><?php esc_html_e( 'Last seen:', 'farovation-wp-doctor-central' ); ?></strong> <?php echo esc_html( (string) $site->last_seen_at ); ?></p>

	<?php if ( '' !== $recorded ) : ?>
		<div class="notice notice-<?php echo 0 === strpos( $recorded, 'FAILED' ) ? 'error' : 'success'; ?>"><p><?php echo esc_html( $recorded ); ?></p></div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Current snapshot', 'farovation-wp-doctor-central' ); ?></h2>
	<table class="widefat striped">
		<tbody>
			<tr><th><?php esc_html_e( 'Health score', 'farovation-wp-doctor-central' ); ?></th><td><?php echo esc_html( (string) $site->last_health ); ?>/100</td></tr>
			<tr><th><?php esc_html_e( 'Open critical / high / medium / total', 'farovation-wp-doctor-central' ); ?></th>
				<td><?php echo esc_html( (int) ( $open['critical'] ?? 0 ) . ' / ' . (int) ( $open['high'] ?? 0 ) . ' / ' . (int) ( $open['medium'] ?? 0 ) . ' / ' . (int) ( $open['total'] ?? 0 ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'WordPress / PHP', 'farovation-wp-doctor-central' ); ?></th>
				<td><?php echo esc_html( ( $payload['wordpress_version'] ?? '-' ) . ' / ' . ( $payload['php_version'] ?? '-' ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'Requests (24h)', 'farovation-wp-doctor-central' ); ?></th>
				<td><?php echo esc_html( (string) (int) ( $payload['metrics_summary']['requests_24h'] ?? 0 ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'Protected paths', 'farovation-wp-doctor-central' ); ?></th>
				<td><code><?php echo esc_html( implode( ', ', (array) ( $payload['service_status']['protected_paths'] ?? array() ) ) ); ?></code></td></tr>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Remote actions', 'farovation-wp-doctor-central' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Signed admin commands sent to the site. The site must have “Allow remote actions” enabled in its settings. Every action is confirmed here and recorded on the site.', 'farovation-wp-doctor-central' ); ?></p>
	<?php foreach ( array( 'scan' => __( 'Run scan now', 'farovation-wp-doctor-central' ) ) as $act => $label ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
			<?php wp_nonce_field( 'fwd_central_command_' . (int) $site->id ); ?>
			<input type="hidden" name="action" value="fwd_central_command" />
			<input type="hidden" name="site_id" value="<?php echo esc_attr( (string) $site->id ); ?>" />
			<input type="hidden" name="action_type" value="<?php echo esc_attr( $act ); ?>" />
			<?php submit_button( $label, 'secondary', 'submit', false ); ?>
		</form>
	<?php endforeach; ?>

	<p><strong><?php esc_html_e( 'Apply a fix / rollback:', 'farovation-wp-doctor-central' ); ?></strong></p>
	<?php
	$events = isset( $payload['open_events'] ) ? array() : array();
	// The site payload intentionally carries counts only; use the site's event
	// ids when it reports them under recent_events.
	$recent_events = isset( $payload['recent_events'] ) && is_array( $payload['recent_events'] ) ? $payload['recent_events'] : array();
	?>
		<?php if ( empty( $recent_events ) ) : ?>
			<p class="description"><?php esc_html_e( 'No fixable event ids reported yet. Run a scan on the site and report again.', 'farovation-wp-doctor-central' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'ID', 'farovation-wp-doctor-central' ); ?></th><th><?php esc_html_e( 'Severity', 'farovation-wp-doctor-central' ); ?></th><th><?php esc_html_e( 'Title', 'farovation-wp-doctor-central' ); ?></th><th><?php esc_html_e( 'Action', 'farovation-wp-doctor-central' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $recent_events as $ev ) : ?>
						<tr>
							<td><?php echo esc_html( (string) ( $ev['id'] ?? '' ) ); ?></td>
							<td><?php echo esc_html( (string) ( $ev['severity'] ?? '' ) ); ?></td>
							<td><?php echo esc_html( (string) ( $ev['title'] ?? '' ) ); ?></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php wp_nonce_field( 'fwd_central_command_' . (int) $site->id ); ?>
									<input type="hidden" name="action" value="fwd_central_command" />
									<input type="hidden" name="site_id" value="<?php echo esc_attr( (string) $site->id ); ?>" />
									<input type="hidden" name="action_type" value="fix" />
									<input type="hidden" name="target" value="<?php echo esc_attr( (string) (int) ( $ev['id'] ?? 0 ) ); ?>" />
									<?php submit_button( __( 'Apply fix', 'farovation-wp-doctor-central' ), 'primary small', 'submit', false ); ?>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

	<h2><?php esc_html_e( 'Health history', 'farovation-wp-doctor-central' ); ?></h2>
	<table class="widefat striped">
		<thead><tr><th><?php esc_html_e( 'Received', 'farovation-wp-doctor-central' ); ?></th><th><?php esc_html_e( 'Health', 'farovation-wp-doctor-central' ); ?></th><th><?php esc_html_e( 'Critical', 'farovation-wp-doctor-central' ); ?></th><th><?php esc_html_e( 'High', 'farovation-wp-doctor-central' ); ?></th><th><?php esc_html_e( 'Total open', 'farovation-wp-doctor-central' ); ?></th></tr></thead>
		<tbody>
			<?php foreach ( $reports as $r ) : ?>
				<tr>
					<td><?php echo esc_html( (string) $r->received_at ); ?></td>
					<td><?php echo esc_html( (string) $r->health_score ); ?></td>
					<td><?php echo esc_html( (string) $r->open_critical ); ?></td>
					<td><?php echo esc_html( (string) $r->open_high ); ?></td>
					<td><?php echo esc_html( (string) $r->open_total ); ?></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( empty( $reports ) ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No reports received yet.', 'farovation-wp-doctor-central' ); ?></td></tr>
			<?php endif; ?>
		</tbody>
	</table>
</div>