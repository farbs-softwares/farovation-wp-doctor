<?php
/**
 * Sites list + add form.
 *
 * @package Farovation_WpDoctor_Central
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$added = isset( $_GET['added'] ) ? sanitize_key( wp_unslash( $_GET['added'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Sites', 'farovation-wp-doctor-central' ); ?></h1>
	<?php if ( '' !== $added ) : ?>
		<div class="notice notice-success"><p><?php echo esc_html( sprintf(
			/* translators: %s: site id. */
			__( 'Site %s saved. Copy its API key into the site plugin (Settings → Central reporting → Shared site key).', 'farovation-wp-doctor-central' ),
			$added
		) ); ?></p></div>
	<?php endif; ?>

	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Label', 'farovation-wp-doctor-central' ); ?></th>
				<th><?php esc_html_e( 'Site URL', 'farovation-wp-doctor-central' ); ?></th>
				<th><?php esc_html_e( 'Site id', 'farovation-wp-doctor-central' ); ?></th>
				<th><?php esc_html_e( 'API key', 'farovation-wp-doctor-central' ); ?></th>
				<th><?php esc_html_e( 'Active', 'farovation-wp-doctor-central' ); ?></th>
				<th><?php esc_html_e( 'Detail', 'farovation-wp-doctor-central' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $sites as $s ) : ?>
				<tr>
					<td><?php echo esc_html( $s->label ); ?></td>
					<td><code><?php echo esc_html( $s->site_url ); ?></code></td>
					<td><code><?php echo esc_html( $s->site_id ); ?></code></td>
					<td><code style="word-break:break-all"><?php echo esc_html( $s->api_key ); ?></code></td>
					<td><?php echo (int) $s->active ? esc_html__( 'yes', 'farovation-wp-doctor-central' ) : esc_html__( 'no', 'farovation-wp-doctor-central' ); ?></td>
					<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=fwd-central-site&id=' . (int) $s->id ) ); ?>"><?php esc_html_e( 'Open', 'farovation-wp-doctor-central' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( empty( $sites ) ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No sites registered yet.', 'farovation-wp-doctor-central' ); ?></td></tr>
			<?php endif; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Add / update a site', 'farovation-wp-doctor-central' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'fwd_central_add_site' ); ?>
		<input type="hidden" name="action" value="fwd_central_add_site" />
		<table class="form-table" role="presentation">
			<tr><th><label for="fwd-c-siteid"><?php esc_html_e( 'Site id', 'farovation-wp-doctor-central' ); ?></label></th>
				<td><input type="text" name="site_id" id="fwd-c-siteid" class="regular-text" required />
				<p class="description"><?php esc_html_e( 'Same value as the site’s Central site id setting.', 'farovation-wp-doctor-central' ); ?></p></td></tr>
			<tr><th><label for="fwd-c-url"><?php esc_html_e( 'Site URL', 'farovation-wp-doctor-central' ); ?></label></th>
				<td><input type="url" name="site_url" id="fwd-c-url" class="regular-text code" placeholder="https://client.example.com" required /></td></tr>
			<tr><th><label for="fwd-c-label"><?php esc_html_e( 'Label', 'farovation-wp-doctor-central' ); ?></label></th>
				<td><input type="text" name="label" id="fwd-c-label" class="regular-text" /></td></tr>
			<tr><th><label for="fwd-c-key"><?php esc_html_e( 'API key (leave empty to generate)', 'farovation-wp-doctor-central' ); ?></label></th>
				<td><input type="text" name="api_key" id="fwd-c-key" class="regular-text code" /></td></tr>
		</table>
		<?php submit_button( __( 'Save site', 'farovation-wp-doctor-central' ) ); ?>
	</form>
</div>