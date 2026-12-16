<?php
/**
 * Fix sensitive file permissions.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Fixes;

defined( 'ABSPATH' ) || exit;

/**
 * Tightens permissions on sensitive files (wp-config.php, .htaccess) that are
 * currently world/group writable. Records the original mode in rollback data
 * so chmod can be restored.
 */
final class FilePermissionsFix implements Fix {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'file-permissions';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'Restrict sensitive file permissions', 'farovation-wp-doctor' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Sets 644/640 on wp-config.php and .htaccess that are group/world writable. Original modes are stored for rollback.', 'farovation-wp-doctor' );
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
	 * Files targeted by this fix.
	 *
	 * @return string[]
	 */
	private function target_files(): array {
		$files = array( ABSPATH . 'wp-config.php' );
		if ( file_exists( ABSPATH . '.htaccess' ) ) {
			$files[] = ABSPATH . '.htaccess';
		}
		return $files;
	}

	/**
	 * Find writable targets.
	 *
	 * @return array<int,array{path:string,mode:int}>
	 */
	private function writable_targets(): array {
		$writable = array();
		foreach ( $this->target_files() as $file ) {
			if ( ! file_exists( $file ) ) {
				continue;
			}
			$perms = @fileperms( $file );
			if ( false === $perms ) {
				continue;
			}
			// Group-writable (0020) or world-writable (0002) only; 640/644 is
			// already safe and is not touched.
			$insecure = (bool) ( ( $perms & 0x0010 ) || ( $perms & 0x0002 ) );
			if ( $insecure ) {
				$writable[] = array( 'path' => $file, 'mode' => $perms & 0777 );
			}
		}
		return $writable;
	}

	/**
	 * {@inheritDoc}
	 */
	public function dry_run( FixRequest $request ): FixResult {
		$targets = $this->writable_targets();
		if ( empty( $targets ) ) {
			return FixResult::skipped( __( 'No writable sensitive files found.', 'farovation-wp-doctor' ) );
		}

		$list = implode( ', ', array_map( static function ( $t ) {
			return basename( $t['path'] );
		}, $targets ) );

		return FixResult::dry( sprintf(
			/* translators: %s: list of file names. */
			__( 'Files to secure: %s.', 'farovation-wp-doctor' ),
			$list
		) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply( FixRequest $request ): FixResult {
		$targets = $this->writable_targets();
		if ( empty( $targets ) ) {
			return FixResult::skipped( __( 'No writable sensitive files found.', 'farovation-wp-doctor' ) );
		}

		$changed = array();
		foreach ( $targets as $t ) {
			$result = @chmod( $t['path'], 0644 );
			if ( $result ) {
				$changed[] = array(
					'path'        => $t['path'],
					'old_mode'    => (int) $t['mode'],
					'new_mode'    => 0644,
					'before_hash' => hash_file( 'sha256', $t['path'] ) ?: '',
					'after_hash'  => hash_file( 'sha256', $t['path'] ) ?: '',
				);
			}
		}

		if ( empty( $changed ) ) {
			return FixResult::failed( __( 'chmod failed for every target.', 'farovation-wp-doctor' ) );
		}

		return new FixResult(
			FixResult::OK,
			sprintf(
				/* translators: %s: number of files changed. */
				__( 'Restricted permissions on %s file(s).', 'farovation-wp-doctor' ),
				number_format_i18n( count( $changed ) )
			),
			array(
				'targets'     => $changed,
				'backup_path' => '',
				'affected'    => count( $changed ),
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rollback( FixRequest $request ): FixResult {
		$data = $this->rollback_data( $request->change_id() );
		if ( empty( $data['targets'] ) ) {
			return FixResult::failed( __( 'No rollback data available for permissions fix.', 'farovation-wp-doctor' ) );
		}

		$restored = 0;
		foreach ( (array) $data['targets'] as $t ) {
			if ( file_exists( (string) $t['path'] ) ) {
				@chmod( $t['path'], (int) $t['old_mode'] );
				$restored++;
			}
		}

		return FixResult::ok( sprintf(
			/* translators: %s: number restored. */
			__( 'Restored original permissions on %s file(s).', 'farovation-wp-doctor' ),
			number_format_i18n( $restored )
		) );
	}

	/**
	 * Fetch rollback_data from the change row.
	 *
	 * @param int $change_id Change id.
	 * @return array<string,mixed>
	 */
	private function rollback_data( int $change_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'fwd_changes';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT rollback_data FROM {$table} WHERE id = %d", $change_id ) );
		if ( ! $row ) {
			return array();
		}
		$data = json_decode( (string) $row->rollback_data, true );
		return is_array( $data ) ? $data : array();
	}
}
