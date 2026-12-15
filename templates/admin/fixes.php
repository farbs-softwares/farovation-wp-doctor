<?php
/**
 * Fixes history page template.
 *
 * @package Farovation_WpDoctor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap fwd-admin">
	<h1><?php esc_html_e( 'Fixes history', 'farovation-wp-doctor' ); ?></h1>
	<p class="description">
		<?php esc_html_e( 'Every applied change is listed here with its backup reference. Use Rollback to revert any change.', 'farovation-wp-doctor' ); ?>
	</p>

	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'ID', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Type', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Target', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Before hash', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'After hash', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Actor', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Status', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Applied at', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Action', 'farovation-wp-doctor' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $changes ) ) : ?>
				<tr><td colspan="9"><?php esc_html_e( 'No changes have been recorded yet.', 'farovation-wp-doctor' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $changes as $change ) : ?>
				<tr>
					<td><?php echo esc_html( (string) $change->id ); ?></td>
					<td><code><?php echo esc_html( $change->change_type ); ?></code></td>
					<td><?php echo esc_html( $change->target ); ?></td>
					<td><code><?php echo esc_html( substr( $change->before_hash, 0, 10 ) ); ?></code></td>
					<td><code><?php echo esc_html( substr( $change->after_hash, 0, 10 ) ); ?></code></td>
					<td><?php echo esc_html( $change->actor ); ?></td>
					<td><?php echo esc_html( $change->status ); ?></td>
					<td><?php echo esc_html( $change->created_at ); ?></td>
					<td>
						<?php if ( 'rolled_back' !== $change->status ) : ?>
							<form method="post" onsubmit="return confirm('<?php echo esc_js( __( 'Roll back this change?', 'farovation-wp-doctor' ) ); ?>')">
								<?php wp_nonce_field( 'fwd_rollback_' . (int) $change->id ); ?>
								<input type="hidden" name="fwd_action" value="rollback" />
								<input type="hidden" name="change_id" value="<?php echo esc_attr( (string) $change->id ); ?>" />
								<?php submit_button( __( 'Rollback', 'farovation-wp-doctor' ), 'secondary small', 'submit', false ); ?>
							</form>
						<?php else : ?>
							<?php esc_html_e( '—', 'farovation-wp-doctor' ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Available fixes', 'farovation-wp-doctor' ); ?></h2>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Fix', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Risk', 'farovation-wp-doctor' ); ?></th>
				<th><?php esc_html_e( 'Low risk', 'farovation-wp-doctor' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $catalogue as $fix ) : ?>
				<tr>
					<td><code><?php echo esc_html( $fix['id'] ); ?></code><br /><strong><?php echo esc_html( $fix['title'] ); ?></strong><br /><?php echo esc_html( $fix['description'] ); ?></td>
					<td><?php echo esc_html( $fix['risk'] ); ?></td>
					<td><?php echo $fix['low_risk'] ? esc_html__( 'yes', 'farovation-wp-doctor' ) : esc_html__( 'no', 'farovation-wp-doctor' ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>