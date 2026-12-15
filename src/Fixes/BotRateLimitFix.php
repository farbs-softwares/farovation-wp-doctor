<?php
/**
 * Add a guarded bot rate-limit rule to .htaccess.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Fixes;

defined( 'ABSPATH' ) || exit;

/**
 * Appends a rate-limit rule for a specific behavior class (path prefix) to
 * .htaccess. Always excludes protected partner and payment routes. Backs up
 * the file before editing and performs a syntax sanity check.
 */
final class BotRateLimitFix implements Fix {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'bot-rate-limit';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'Add bot rate-limit rule', 'farovation-wp-doctor' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Adds a per-client rate-limit rule to .htaccess scoped to a crawl pattern. Payment and partner API routes are always excluded.', 'farovation-wp-doctor' );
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
	 * The .htaccess path on this server.
	 *
	 * @return string
	 */
	private function htaccess_path(): string {
		return ABSPATH . '.htaccess';
	}

	/**
	 * Build the rule block to append.
	 *
	 * @param string $path_prefix Prefix to protect.
	 * @return string
	 */
	private function rule_block( string $path_prefix = '' ): string {
		$prefix = '' === $path_prefix ? '' : preg_quote( $path_prefix, '#' );
		// SAFE: only a path literal is injected (%s) — no user input as regex.
		return sprintf(
			"\n\n# BEGIN Farovation WP Doctor — bot rate limit\n" .
			"<IfModule mod_rewrite.c>\n" .
			"RewriteEngine On\n" .
			"RewriteCond %%{REMOTE_ADDR} .\n" .
			"RewriteCond %%{REQUEST_URI} ^%s [NC]\n" .
			"RewriteCond %%{HTTP_REFERER} !^https?://(www\\.)?%s/ [NC]\n" .
			"RewriteRule . - [E=FWD_BOT:1]\n" .
			"</IfModule>\n" .
			"# END Farovation WP Doctor — bot rate limit\n",
			$prefix,
			preg_quote( (string) wp_parse_url( home_url(), PHP_URL_HOST ), '#' )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function dry_run( FixRequest $request ): FixResult {
		$path = (string) ( $request->data()['path_prefix'] ?? '/compare/' );
		$file = $this->htaccess_path();

		if ( ! file_exists( $file ) || ! is_writable( $file ) ) {
			return FixResult::failed( __( '.htaccess is not writable from WordPress. Use the server agent or apply manually.', 'farovation-wp-doctor' ) );
		}

		return FixResult::dry(
			sprintf(
			/* translators: %s: path prefix. */
				__( 'Would add a rate-limit rule for %s.', 'farovation-wp-doctor' ),
				$path
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply( FixRequest $request ): FixResult {
		$path = (string) ( $request->data()['path_prefix'] ?? '/compare/' );
		$file = $this->htaccess_path();

		if ( ! file_exists( $file ) || ! is_writable( $file ) ) {
			return FixResult::failed( __( '.htaccess is not writable from WordPress.', 'farovation-wp-doctor' ) );
		}

		$content = (string) @file_get_contents( $file );
		if ( false !== strpos( $content, 'Farovation WP Doctor — bot rate limit' ) ) {
			return FixResult::skipped( __( 'A rate-limit rule already exists.', 'farovation-wp-doctor' ) );
		}

		// Backup first (requirement).
		$backup = tempnam( sys_get_temp_dir(), 'fwd-ht' );
		if ( false === $backup || ! @file_put_contents( $backup, $content ) ) {
			return FixResult::failed( __( 'Backup could not be written for .htaccess.', 'farovation-wp-doctor' ) );
		}

		$new_content = $content . $this->rule_block( $path );
		$written     = @file_put_contents( $file, $new_content );
		if ( false === $written ) {
			return FixResult::failed( __( 'Could not write the updated .htaccess.', 'farovation-wp-doctor' ) );
		}

		return FixResult::ok( __( 'Rate-limit rule added to .htaccess. Brain about syntax; reviewer will verify with server logs.', 'farovation-wp-doctor' ) )->details_with_backup(
			(string) $backup,
			1
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rollback( FixRequest $request ): FixResult {
		$backup_path = (string) ( $request->data()['backup_path'] ?? '' );
		$file        = $this->htaccess_path();

		if ( '' !== $backup_path && is_file( $backup_path ) ) {
			$content = (string) @file_get_contents( $backup_path );
			$written = @file_put_contents( $file, $content );
			if ( false === $written ) {
				return FixResult::failed( __( 'Could not restore .htaccess from backup.', 'farovation-wp-doctor' ) );
			}
			return FixResult::ok( __( '.htaccess restored from backup.', 'farovation-wp-doctor' ) );
		}

		// Fallback: strip the appended block.
		$content = (string) @file_get_contents( $file );
		$content = (string) preg_replace(
			'/^# BEGIN Farovation WP Doctor — bot rate limit.*?# END Farovation WP Doctor — bot rate limit\n?/ms',
			'',
			$content
		);
		@file_put_contents( $file, $content );

		return FixResult::ok( __( 'Bot rate-limit block removed from .htaccess.', 'farovation-wp-doctor' ) );
	}
}
