<?php
/**
 * Backup manager: copies files before any modification.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Fixes;

use Farovation\WpDoctor\Logging\Logger;
use Farovation\WpDoctor\Support\Fingerprint;

defined( 'ABSPATH' ) || exit;

/**
 * Handles verified backup creation for files and whole-option snapshots
 * before any auto-fix is applied. Backup files live outside the public web
 * root when possible, and every backup is recorded so rollback is always
 * possible.
 */
final class BackupManager {

	/**
	 * Backup base directory (resolved once per request).
	 *
	 * @var string|null
	 */
	private $backup_dir;

	/**
	 * Determines the backup base dir: keeps it under wp-content/uploads/fwd
	 * (already outside plugin root). Best effort: preferred external dir via
	 * filter fwd_backup_dir.
	 *
	 * @return string
	 */
	public function base_dir(): string {
		if ( null !== $this->backup_dir ) {
			return $this->backup_dir;
		}

		/**
		 * Filter the absolute backup directory. Use a path outside the public
		 * web root when possible.
		 *
		 * @param string $dir Default backup dir.
		 */
		$filtered = apply_filters( 'fwd_backup_dir', '' );
		if ( is_string( $filtered ) && '' !== trim( $filtered ) ) {
			$this->backup_dir = untrailingslashit( trim( $filtered ) );
		} else {
			$upload          = wp_upload_dir();
			$this->backup_dir = trailingslashit( $upload['basedir'] ) . 'fwd/backups';
		}

		wp_mkdir_p( $this->backup_dir );

		// Prevent index access.
		if ( ! is_file( $this->backup_dir . '/index.php' ) ) {
			$this->write_protection( $this->backup_dir );
		}

		return $this->backup_dir;
	}

	/**
	 * Write index.php + htaccess protection into a private dir.
	 *
	 * @param string $dir Directory.
	 * @return void
	 */
	private function write_protection( string $dir ): void {
		@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		@file_put_contents( $dir . '/.htaccess', "Deny from all\n" );
	}

	/**
	 * Create a backup copy of a file. Returns the backup path or '' on
	 * failure.
	 *
	 * @param string $absolute_file Absolute path to file.
	 * @return string Backup path (or '' on failure).
	 */
	public function backup_file( string $absolute_file ): string {
		if ( ! is_file( $absolute_file ) || ! is_readable( $absolute_file ) ) {
			Logger::warning( 'Cannot backup unreadable file', array( 'file' => wp_normalize_path( $absolute_file ) ) );
			return '';
		}

		$dir = $this->base_dir();
		if ( ! is_writable( $dir ) ) {
			Logger::error( 'Backup dir not writable', array( 'dir' => $dir ) );
			return '';
		}

		$stamp     = gmdate( 'Ymd-His' );
		$safe_name = sanitize_file_name( basename( $absolute_file ) );
		if ( '' === $safe_name ) {
			$safe_name = 'file';
		}
		$target = $dir . '/' . $safe_name . '.' . $stamp . '.bak';

		if ( ! copy( $absolute_file, $target ) ) {
			Logger::error( 'Backup copy failed', array( 'src' => wp_normalize_path( $absolute_file ), 'dst' => $target ) );
			return '';
		}

		Logger::debug( 'File backed up', array( 'src' => wp_normalize_path( $absolute_file ), 'dst' => $target ) );
		return $target;
	}

	/**
	 * Restore a file from a backup path.
	 *
	 * @param string $backup_path Backup path.
	 * @param string $target_path Target path to write.
	 * @return bool
	 */
	public function restore_file( string $backup_path, string $target_path ): bool {
		if ( ! is_file( $backup_path ) || ! is_readable( $backup_path ) ) {
			return false;
		}

		// Guard: never restore outside the target path (path traversal check).
		$real_backup = realpath( $backup_path );
		$base_real   = realpath( $this->base_dir() );
		if ( false === $real_backup || false === $base_real || 0 !== strpos( $real_backup, $base_real ) ) {
			Logger::error( 'Refusing to restore outside backup dir', array( 'backup' => wp_normalize_path( $backup_path ) ) );
			return false;
		}

		$ok = copy( $backup_path, $target_path );
		if ( $ok ) {
			Logger::info( 'File restored', array( 'src' => wp_normalize_path( $backup_path ), 'dst' => wp_normalize_path( $target_path ) ) );
		} else {
			Logger::error( 'Restore copy failed', array( 'src' => wp_normalize_path( $backup_path ), 'dst' => wp_normalize_path( $target_path ) ) );
		}
		return $ok;
	}

	/**
	 * Verify disk has enough free space to be safe hosting the given size.
	 *
	 * @param int $needed_bytes Bytes needed.
	 * @return bool
	 */
	public function has_disk_space( int $needed_bytes ): bool {
		$dir   = $this->base_dir();
		$free  = (int) @disk_free_space( $dir );
		return $free > ( $needed_bytes + 50 * 1024 * 1024 ); // +50MB buffer.
	}

	/**
	 * Snapshot a whole option value for rollback (used for settings changes).
	 *
	 * @param string $option Option name.
	 * @return string JSON snapshot id.
	 */
	public function snapshot_option( string $option ): string {
		$dir   = $this->base_dir();
		$value = get_option( $option, null );
		$id    = 'opt-' . gmdate( 'Ymd-His' ) . '-' . substr( md5( $option ), 0, 8 );
		$file  = $dir . '/' . $id . '.json';

		@file_put_contents( $file, wp_json_encode( array( 'option' => $option, 'value' => $value ) ) );

		return $file;
	}

	/**
	 * Restore an option snapshot.
	 *
	 * @param string $snapshot_file Snapshot file path.
	 * @return bool
	 */
	public function restore_option( string $snapshot_file ): bool {
		if ( ! is_file( $snapshot_file ) || ! is_readable( $snapshot_file ) ) {
			return false;
		}
		$data = json_decode( (string) file_get_contents( $snapshot_file ), true );
		if ( ! is_array( $data ) || ! isset( $data['option'] ) ) {
			return false;
		}
		if ( null === $data['value'] ) {
			delete_option( (string) $data['option'] );
		} else {
			update_option( (string) $data['option'], $data['value'], false );
		}
		return true;
	}

	/**
	 * Generate a human-friendly change identifier for emails.
	 *
	 * @param int $change_id DB id.
	 * @return string
	 */
	public static function change_id_label( int $change_id ): string {
		return 'change-' . $change_id;
	}
}
