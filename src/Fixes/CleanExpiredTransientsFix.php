<?php
/**
 * Clean expired transients fix.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Fixes;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes expired transients from wp_options after backing up the affected
 * option rows. Low risk and fully reversible via the backup file.
 */
final class CleanExpiredTransientsFix implements Fix {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'clean-expired-transients';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'Clean expired transients', 'farovation-wp-doctor' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Removes expired _transient_ and _transient_timeout_ rows from wp_options after backing them up. Safe, reversible.', 'farovation-wp-doctor' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk(): string {
		return 'low';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_low_risk(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function dry_run( FixRequest $request ): FixResult {
		global $wpdb;

		$expired = $this->expired_rows( $wpdb );

		if ( 0 === count( $expired ) ) {
			return FixResult::skipped( __( 'No expired transients to clean.', 'farovation-wp-doctor' ) );
		}

		return FixResult::dry( sprintf(
			/* translators: %s: count of expired transients. */
			__( 'Expired transients: %s. Backup will be taken before deletion.', 'farovation-wp-doctor' ),
			number_format_i18n( count( $expired ) )
		) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply( FixRequest $request ): FixResult {
		global $wpdb;

		$expired = $this->expired_rows( $wpdb );
		if ( 0 === count( $expired ) ) {
			return FixResult::skipped( __( 'No expired transients to clean.', 'farovation-wp-doctor' ) );
		}

		// Backup all affected option rows to a JSON snapshot file.
		$dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'fwd/backups';
		wp_mkdir_p( $dir );
		$stamp = gmdate( 'Ymd-His' );
		$file  = $dir . '/transients.' . $stamp . '.json';

		$ids    = array_column( $expired, 'option_id' );
		$backup = array(
			'table'  => $wpdb->options,
			'rows'   => array_map(
				static function ( $row ) {
					return array(
						'option_id'    => (int) $row->option_id,
						'option_name'  => $row->option_name,
						'option_value' => $row->option_value,
						'autoload'     => $row->autoload,
					);
				},
				$expired
			),
		);

		$written = @file_put_contents( $file, wp_json_encode( $backup ) );
		if ( false === $written ) {
			return FixResult::failed( __( 'Could not write ephemeral backup file.', 'farovation-wp-doctor' ) );
		}

		$count = 0;
		foreach ( (array) $ids as $id ) {
			$wpdb->delete( $wpdb->options, array( 'option_id' => (int) $id ) );
			$count++;
		}

		// Cache invalidation.
		wp_cache_flush_group( 'options' );
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}

		return FixResult::ok( sprintf(
			/* translators: %s: count of removed transients. */
			__( 'Removed %s expired transient rows. Backup: id below.', 'farovation-wp-doctor' ),
			number_format_i18n( $count )
		) )->details_with_backup( $file, $count );
	}

	/**
	 * {@inheritDoc}
	 */
	public function rollback( FixRequest $request ): FixResult {
		$backup_path = (string) ( $request->data()['backup_path'] ?? '' );
		$change_id   = $request->change_id();

		// If we have a change row with rollback_data we can look it up directly.
		if ( $change_id > 0 ) {
			$backup_path = $this->resolve_backup_from_change( $change_id );
		}

		if ( '' === $backup_path || ! is_file( $backup_path ) ) {
			return FixResult::failed( __( 'Could not locate the transient backup file for rollback.', 'farovation-wp-doctor' ) );
		}

		$data = json_decode( (string) file_get_contents( $backup_path ), true );
		if ( ! is_array( $data ) || empty( $data['rows'] ) ) {
			return FixResult::failed( __( 'Transient backup file is not valid.', 'farovation-wp-doctor' ) );
		}

		global $wpdb;
		$restored = 0;
		foreach ( (array) $data['rows'] as $row ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_id = %d", (int) $row['option_id'] )
			);
			if ( $exists ) {
				$wpdb->update(
					$wpdb->options,
					array(
						'option_name'  => $row['option_name'],
						'option_value' => $row['option_value'],
						'autoload'     => $row['autoload'],
					),
					array( 'option_id' => (int) $row['option_id'] )
				);
			} else {
				$wpdb->insert(
					$wpdb->options,
					array(
						'option_id'    => (int) $row['option_id'],
						'option_name'  => $row['option_name'],
						'option_value' => $row['option_value'],
						'autoload'     => $row['autoload'],
					),
					array( '%d', '%s', '%s', '%s' )
				);
			}
			$restored++;
		}

		wp_cache_flush();

		return FixResult::ok( sprintf(
			/* translators: %s: count restored. */
			__( 'Restored %s transient rows from backup.', 'farovation-wp-doctor' ),
			number_format_i18n( $restored )
		) );
	}

	/**
	 * Select all expired transient rows (both value and timeout pairs).
	 *
	 * @param \wpdb $wpdb Global $wpdb.
	 * @return object[]
	 */
	private function expired_rows( $wpdb ): array {
		if ( ! $wpdb instanceof \wpdb ) {
			return array();
		}

		$now = time();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_id, option_name, option_value, autoload
				 FROM {$wpdb->options}
				 WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$now
			)
		);

		$ids = array();
		foreach ( (array) $rows as $row ) {
			$ids[] = (int) $row->option_id;
			$transient = substr( $row->option_name, strlen( '_transient_timeout_' ) );
			if ( false !== $transient && '' !== $transient ) {
				$value_row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT option_id FROM {$wpdb->options} WHERE option_name = %s",
						'_transient_' . $transient
					)
				);
				if ( $value_row ) {
					$ids[] = (int) $value_row->option_id;
				}
			}
		}

		if ( empty( $ids ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$all = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->options} WHERE option_id IN ($placeholders)",
				...$ids
			)
		);

		return is_array( $all ) ? $all : array();
	}

	/**
	 * Find the backup path from the change-row rollback_data.
	 *
	 * @param int $change_id Change id.
	 * @return string
	 */
	private function resolve_backup_from_change( int $change_id ): string {
		global $wpdb;
			if ( ! $wpdb instanceof \wpdb ) {
				return '';
			}
		$table = $wpdb->prefix . 'fwd_changes';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT rollback_data FROM {$table} WHERE id = %d", $change_id ) );
		if ( ! $row ) {
			return '';
		}
		$data = json_decode( (string) $row->rollback_data, true );
		return is_array( $data ) && ! empty( $data['backup_path'] ) ? (string) $data['backup_path'] : '';
	}
}
