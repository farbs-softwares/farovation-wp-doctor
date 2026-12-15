<?php
/**
 * Status page template.
 *
 * @package Farovation_WpDoctor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap fwd-admin">
	<h1><?php esc_html_e( 'Farovation WP Doctor', 'farovation-wp-doctor' ); ?></h1>

	<div class="fwd-status-grid">
		<div class="fwd-card fwd-score">
			<h2><?php esc_html_e( 'Health score', 'farovation-wp-doctor' ); ?></h2>
			<div class="fwd-score-value" data-score="<?php echo esc_attr( (string) $score ); ?>"><?php echo esc_html( (string) $score ); ?> / 100</div>
			<ul class="fwd-breakdown">
				<?php foreach ( $breakdown as $severity => $count ) : ?>
					<li class="fwd-sev fwd-sev-<?php echo esc_attr( $severity ); ?>">
						<span><?php echo esc_html( $severity ); ?></span>
						<strong><?php echo esc_html( (string) $count ); ?></strong>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>

		<div class="fwd-card">
			<h2><?php esc_html_e( 'Key status', 'farovation-wp-doctor' ); ?></h2>
			<table class="widefat striped">
				<tbody>
					<tr><th><?php esc_html_e( 'Last scan', 'farovation-wp-doctor' ); ?></th><td><?php echo esc_html( (string) get_option( 'fwd_last_scan', __( 'never', 'farovation-wp-doctor' ) ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Last email', 'farovation-wp-doctor' ); ?></th><td><?php echo esc_html( (string) get_option( 'fwd_last_email', __( 'never', 'farovation-wp-doctor' ) ) ); ?></td></tr>
					<tr>
						<th><?php esc_html_e( 'WP-Cron', 'farovation-wp-doctor' ); ?></th>
						<td><?php echo ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ? esc_html__( 'disabled (OS scheduler expected)', 'farovation-wp-doctor' ) : esc_html__( 'enabled on visits', 'farovation-wp-doctor' ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'OPcache', 'farovation-wp-doctor' ); ?></th>
						<td><?php echo \Farovation\WpDoctor\Support\Compat::is_opcache_available() ? esc_html__( 'available', 'farovation-wp-doctor' ) : esc_html__( 'not loaded', 'farovation-wp-doctor' ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Protected partner paths', 'farovation-wp-doctor' ); ?></th>
						<td>
							<?php if ( empty( $protected ) ) : ?>
								<?php esc_html_e( 'none detected', 'farovation-wp-doctor' ); ?>
							<?php else : ?>
								<code><?php echo esc_html( implode( ', ', $protected ) ); ?></code>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Email alerts', 'farovation-wp-doctor' ); ?></th>
						<td><?php echo $this->notifier->enabled() ? esc_html__( 'enabled', 'farovation-wp-doctor' ) : esc_html__( 'disabled', 'farovation-wp-doctor' ); ?></td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</div>