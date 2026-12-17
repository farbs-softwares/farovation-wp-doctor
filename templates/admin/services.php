<?php
/**
 * Partner services page template.
 *
 * @package Farovation_WpDoctor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap fwd-admin">
	<h1><?php esc_html_e( 'Partner services', 'farovation-wp-doctor' ); ?></h1>
	<p class="description">
		<?php esc_html_e( 'Services such as Torob and Emalls that send legitimate product traffic are detected here and are excluded from every bot rule. Their API paths are never blocked.', 'farovation-wp-doctor' ); ?>
	</p>

	<h2><?php esc_html_e( 'Detected / configured services', 'farovation-wp-doctor' ); ?></h2>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Service', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Paths', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Plugin', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'External hosts', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Protection', 'farovation-wp-doctor' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $services as $key => $service ) : ?>
				<tr>
					<td><code><?php echo esc_html( $service['label'] ); ?></code></td>
					<td>
						<?php foreach ( (array) $service['paths'] as $svc_path ) : ?>
							<code><?php echo esc_html( $svc_path ); ?></code><br />
						<?php endforeach; ?>
					</td>
					<td>
						<?php foreach ( (array) $service['plugins'] as $svc_plugin ) : ?>
							<code><?php echo esc_html( $svc_plugin ); ?></code><br />
						<?php endforeach; ?>
					</td>
					<td>
						<?php foreach ( (array) $service['external_hosts'] as $host ) : ?>
							<code><?php echo esc_html( $host ); ?></code><br />
						<?php endforeach; ?>
					</td>
					<td>
						<?php if ( in_array( $key, $protected, true ) || $this->service_path_detected( $service, $protected ) ) : ?>
							<span class="fwd-protected"><?php esc_html_e( 'protected (excluded from blocking)', 'farovation-wp-doctor' ); ?></span>
						<?php else : ?>
							<?php esc_html_e( 'not detected yet', 'farovation-wp-doctor' ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Currently protected paths', 'farovation-wp-doctor' ); ?></h2>
	<?php if ( empty( $protected ) ) : ?>
		<p><?php esc_html_e( 'No protected paths recorded. They are added automatically when a scan detects service traffic.', 'farovation-wp-doctor' ); ?></p>
	<?php else : ?>
		<ul class="fwd-path-list">
			<?php foreach ( $protected as $svc_path ) : ?>
				<li><code><?php echo esc_html( $svc_path ); ?></code></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>