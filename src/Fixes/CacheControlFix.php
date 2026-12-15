<?php
/**
 * Fix cache-control headers for static files.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Fixes;

defined( 'ABSPATH' ) || exit;

/**
 * Adds cache-control headers for static assets by appending an .htaccess
 * block (Apache/LiteSpeed). Backs up the file before editing and removes the
 * block on rollback.
 */
final class CacheControlFix implements Fix {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'cache-control-static';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'Add cache headers for static files', 'farovation-wp-doctor' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Adds Cache-Control headers (1 year) for images/CSS/JS via .htaccess, improving repeat-visit performance.', 'farovation-wp-doctor' );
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
	 * The .htaccess path.
	 *
	 * @return string
	 */
	private function htaccess_path(): string {
		return ABSPATH . '.htaccess';
	}

	/**
	 * Block to append.
	 *
	 * @return string
	 */
	private function block(): string {
		return "\n\n# BEGIN Farovation WP Doctor — static cache headers\n" .
			"<IfModule mod_expires.c>\n" .
			"ExpiresActive On\n" .
			"ExpiresByType image/jpg \"access plus 1 year\"\n" .
			"ExpiresByType image/jpeg \"access plus 1 year\"\n" .
			"ExpiresByType image/png \"access plus 1 year\"\n" .
			"ExpiresByType image/webp \"access plus 1 year\"\n" .
			"ExpiresByType text/css \"access plus 1 month\"\n" .
			"ExpiresByType application/javascript \"access plus 1 month\"\n" .
			"</IfModule>\n" .
			"# END Farovation WP Doctor — static cache headers\n";
	}

	/**
	 * {@inheritDoc}
	 */
	public function dry_run( FixRequest $request ): FixResult {
		$file = $this->htaccess_path();
		if ( ! file_exists( $file ) || ! is_writable( $file ) ) {
			return FixResult::failed( __( '.htaccess is not writable from WordPress.', 'farovation-wp-doctor' ) );
		}
		$content = (string) @file_get_contents( $file );
		if ( false !== strpos( $content, 'Farovation WP Doctor — static cache headers' ) ) {
			return FixResult::skipped( __( 'Cache header block already present.', 'farovation-wp-doctor' ) );
		}
		return FixResult::dry( __( 'Would add a static cache-header block to .htaccess.', 'farovation-wp-doctor' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply( FixRequest $request ): FixResult {
		$file = $this->htaccess_path();
		if ( ! file_exists( $file ) || ! is_writable( $file ) ) {
			return FixResult::failed( __( '.htaccess is not writable from WordPress.', 'farovation-wp-doctor' ) );
		}

		$content = (string) @file_get_contents( $file );
		if ( false !== strpos( $content, 'Farovation WP Doctor — static cache headers' ) ) {
			return FixResult::skipped( __( 'Cache header block already present.', 'farovation-wp-doctor' ) );
		}

		$backup = tempnam( sys_get_temp_dir(), 'fwd-cach' );
		if ( false === $backup || ! @file_put_contents( $backup, $content ) ) {
			return FixResult::failed( __( 'Backup could not be written.', 'farovation-wp-doctor' ) );
		}

		if ( false === @file_put_contents( $file, $content . $this->block() ) ) {
			return FixResult::failed( __( 'Could not write updated .htaccess.', 'farovation-wp-doctor' ) );
		}

		return FixResult::ok( __( 'Cache-header block added to .htaccess.', 'farovation-wp-doctor' ) )->details_with_backup( (string) $backup, 1 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function rollback( FixRequest $request ): FixResult {
		$backup_path = (string) ( $request->data()['backup_path'] ?? '' );
		$file        = $this->htaccess_path();

		if ( '' !== $backup_path && is_file( $backup_path ) ) {
			$content = (string) @file_get_contents( $backup_path );
			@file_put_contents( $file, $content );
			return FixResult::ok( __( '.htaccess restored from backup.', 'farovation-wp-doctor' ) );
		}

		$content = (string) @file_get_contents( $file );
		$content = (string) preg_replace(
			'/^# BEGIN Farovation WP Doctor — static cache headers.*?# END Farovation WP Doctor — static cache headers\n?/ms',
			'',
			$content
		);
		@file_put_contents( $file, $content );
		return FixResult::ok( __( 'Cache-header block removed from .htaccess.', 'farovation-wp-doctor' ) );
	}
}
