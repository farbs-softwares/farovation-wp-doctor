<?php
/**
 * Security scanner: file permissions, suspicious code, uploads PHP, REST/XMLRPC.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Scans security-sensitive WordPress aspects without executing anything.
 */
final class SecurityScanner implements Scanner {

	use ScannerHelpers;

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'security';
	}

	/**
	 * {@inheritDoc}
	 */
	public function run( ScanContext $context ): array {
		$findings = array();

		$findings = array_merge( $findings, $this->check_uploads_php( $context ) );
		$findings = array_merge( $findings, $this->check_file_permissions( $context ) );
		$findings = array_merge( $findings, $this->check_wp_config( $context ) );
		$findings = array_merge( $findings, $this->check_rest_api( $context ) );
		$findings = array_merge( $findings, $this->check_xmlrpc( $context ) );
		$findings = array_merge( $findings, $this->check_file_edit( $context ) );

		return $findings;
	}

	/**
	 * PHP files present in the uploads directory.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_uploads_php( ScanContext $context ): array {
		$uploads = wp_upload_dir();
		$basedir = trailingslashit( $uploads['basedir'] ?? '' );

		if ( '' === $basedir || ! is_dir( $basedir ) ) {
			return array();
		}

		// Unpacked directories (excluding `fwd` own dir) contain .php?
		$count = 0;
		foreach ( glob( $basedir . '**/*.php' ) ?: array() as $file ) {
			if ( false !== strpos( $file, '/fwd/' ) ) {
				continue;
			}
			$count++;
		}

		$first_file = '';
		if ( $count > 0 ) {
			foreach ( glob( $basedir . '**/*.php' ) ?: array() as $file ) {
				if ( false === strpos( $file, '/fwd/' ) ) {
					$first_file = $file;
					break;
				}
			}
		}

		if ( $count > 0 ) {
			return array(
				new ScanFinding(
					'security/php_in_uploads',
					'high',
					array( 'php_file_count' => $count, 'example' => $first_file ),
					__( 'PHP files found in uploads directory', 'farovation-wp-doctor' ),
					sprintf(
						/* translators: %s: number of PHP files. */
						__( 'Uploads should never contain executable PHP. Found %s PHP file(s). This is a common malware vector.', 'farovation-wp-doctor' ),
						number_format_i18n( $count )
					),
					array( 'php_file_count' => $count, 'first_file' => wp_normalize_path( $first_file ) ),
					array(
						'action' => 'remove-executable-upload-files',
						'risk'   => 'medium',
						'fix'    => 'block-php-uploads',
					)
				),
			);
		}

		return array();
	}

	/**
	 * Sensitive file permission check (config and htaccess should not be world-writable).
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_file_permissions( ScanContext $context ): array {
		$findings = array();

		$sensitive = array(
			'wp-config.php'            => ABSPATH . 'wp-config.php',
			'.htaccess (Apache)'       => ABSPATH . '.htaccess',
			'nginx.conf (best-effort)' => ABSPATH . 'nginx.conf',
		);

		foreach ( $sensitive as $label => $path ) {
			if ( ! file_exists( $path ) ) {
				continue;
			}
			$perms = @fileperms( $path );
			if ( false === $perms ) {
				continue;
			}
			// Only group-writable (octal 0020) or world-writable (octal 0002)
			// is a risk. Owner-writable 640/644 is the normal, expected mode —
			// especially on DirectAdmin/cPanel where PHP runs as the file owner.
			$group_write = (bool) ( $perms & 0x0010 );
			$world_write = (bool) ( $perms & 0x0002 );

			if ( $group_write || $world_write ) {
				$findings[] = new ScanFinding(
					'security/insecure_file_permissions',
					'medium',
					array( 'path' => wp_normalize_path( $path ) ),
					sprintf(
						/* translators: %s: file name. */
						__( '%s is writable by group or other users', 'farovation-wp-doctor' ),
						$label
					),
					sprintf(
						/* translators: 1: file name, 2: octal permissions. */
						__( '%1$s has permissions %2$s, so accounts other than the owner can modify it. Tighten it to 640 or 644.', 'farovation-wp-doctor' ),
						$label,
						decoct( $perms & 0777 )
					),
					array(
						'path'  => wp_normalize_path( $path ),
						'perms' => decoct( $perms & 0777 ),
					),
					array(
						'action' => 'restrict-file-permissions',
						'risk'   => 'low',
						'fix'    => 'file-permissions',
					)
				);
			}
		}

		// Admin directory write permissions.
		$admin_dir = ABSPATH . 'wp-admin';
		if ( is_dir( $admin_dir ) ) {
			$admin_perms = @fileperms( $admin_dir );
			if ( false !== $admin_perms ) {
				$admin_writable = (bool) ( ( $admin_perms & 0x0010 ) || ( $admin_perms & 0x0002 ) );
				if ( $admin_writable ) {
					$findings[] = new ScanFinding(
						'security/writable_wp_admin',
						'low',
						array( 'dir' => 'wp-admin' ),
						__( 'wp-admin directory is writable by group or other users', 'farovation-wp-doctor' ),
						sprintf(
							/* translators: %s: octal permissions. */
							__( 'The wp-admin directory has permissions %s. It should be 755 so only the owner can write to it.', 'farovation-wp-doctor' ),
							decoct( $admin_perms & 0777 )
						),
						array( 'dir' => 'wp-admin', 'perms' => decoct( $admin_perms & 0777 ) ),
						array( 'action' => 'restrict-file-permissions', 'risk' => 'low', 'fix' => 'file-permissions' )
					);
				}
			}
		}

		return $findings;
	}

	/**
	 * Suspicious wp-config.php patterns.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_wp_config( ScanContext $context ): array {
		$config = ABSPATH . 'wp-config.php';
		if ( ! is_readable( $config ) ) {
			return array();
		}

		$content = '';
		$fp      = @fopen( $config, 'r' );
		if ( $fp ) {
			$content = (string) stream_get_contents( $fp );
			fclose( $fp );
		}
		if ( '' === $content ) {
			return array();
		}

		$suspicious_patterns = array(
			'base64_decode'      => array( 'base64_decode', 'base64_encode' ),
			'exec/eval'          => array( 'eval(', 'shell_exec', 'passthru', 'system(' ),
			'assert_call'        => array( 'assert(' ),
			'create_function'    => array( 'create_function' ),
		);

		$findings = array();
		foreach ( $suspicious_patterns as $label => $patterns ) {
			foreach ( $patterns as $pattern ) {
				if ( false !== strpos( $content, $pattern ) ) {
					$findings[] = new ScanFinding(
						'security/suspicious_wp_config',
						'high',
						array( 'pattern' => $pattern ),
						sprintf(
							/* translators: %s: matched pattern. */
							__( 'Suspicious code pattern "%s" in wp-config.php', 'farovation-wp-doctor' ),
							$label
						),
						sprintf(
							/* translators: %s: matched pattern. */
							__( 'wp-config.php contains "%s" which is a common malware pattern. Review it carefully.', 'farovation-wp-doctor' ),
							$pattern
						),
						array( 'pattern' => $pattern ),
						array( 'action' => 'manual-malware-review', 'risk' => 'high' )
					);
					break;
				}
			}
		}

		return $findings;
	}

	/**
	 * REST API is available / not fully disabled.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_rest_api( ScanContext $context ): array {
		$findings = array();

		// If a plugin filters rest_authentication_errors, do NOT flag; treat as intentional.
		if ( has_filter( 'rest_authentication_errors' ) ) {
			return array();
		}

		$is_rest_disabled = (bool) apply_filters( 'fwd_rest_disabled', false );
		if ( $is_rest_disabled ) {
			$findings[] = new ScanFinding(
				'security/rest_api_disabled',
				'medium',
				array( 'state' => 'disabled' ),
				__( 'REST API is disabled', 'farovation-wp-doctor' ),
				__( 'The REST API is disabled site-wide. WooCommerce and many plugins depend on REST routes; disable only specific endpoints when needed.', 'farovation-wp-doctor' ),
				array( 'state' => 'disabled' ),
				array(
					'action' => 'enable-rest-api',
					'risk'   => 'medium',
					'note'   => __( 'Block only the exact routes you need to lock down, not the whole API.', 'farovation-wp-doctor' ),
				)
			);
		}

		return $findings;
	}

	/**
	 * XML-RPC status: enabled is only an info event.
	 * Note: NEVER auto-block without dependency check (pingbacks, Jetpack…).
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_xmlrpc( ScanContext $context ): array {
		$xmlrpc_enabled = apply_filters( 'xmlrpc_enabled', true );

		if ( ! $xmlrpc_enabled ) {
			return array();
		}

		return array(
			new ScanFinding(
				'security/xmlrpc_enabled',
				'low',
				array( 'state' => 'enabled' ),
				__( 'XML-RPC is enabled', 'farovation-wp-doctor' ),
				__( 'XML-RPC is available. It can be abused for brute force or pingback floods; verify no plugin depends on it before disabling.', 'farovation-wp-doctor' ),
				array( 'state' => 'enabled', 'endpoint' => home_url( '/xmlrpc.php' ) ),
				array(
					'action' => 'consider-disabling-xmlrpc',
					'risk'   => 'low',
					'fix'    => 'disable-xmlrpc',
					'note'   => __( 'Checks active plugin dependencies first; no block if Jetpack or payments rely on it.', 'farovation-wp-doctor' ),
				)
			),
		);
	}

	/**
	 * DISALLOW_FILE_EDIT and file edit ability.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_file_edit( ScanContext $context ): array {
		if ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) {
			return array();
		}

		// This is a server-state check (the constant is undefined): report it
		// from cron/CLI scans too, not only from admin-context requests.
		return array(
			new ScanFinding(
				'security/file_edit_enabled',
				'low',
				array( 'state' => 'enabled' ),
				__( 'File editing from wp-admin is enabled', 'farovation-wp-doctor' ),
				__( 'Plugin and theme files can be edited from the dashboard. Disabling this reduces damage from a compromised admin.', 'farovation-wp-doctor' ),
				array( 'state' => 'enabled' ),
				array(
					'action' => 'define-DISALLOW_FILE_EDIT',
					'risk'   => 'low',
					'guide'  => 'disable-file-edit',
				)
			),
		);
	}
}
