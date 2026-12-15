<?php
/**
 * Human-readable, step-by-step fix guides.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Maps a fix id to concrete solution steps: what to do, who can do it, the
 * exact commands, how to test and how to roll back. Used by the Diagnostics
 * page so every problem shows a runnable remedy — either the plugin applies
 * it (auto-fix) or the right person executes the shown steps.
 */
final class FixGuide {

	/**
	 * Return the steps for a fix id.
	 *
	 * @param string              $fix_id   Fix id.
	 * @param array<string,mixed> $evidence Evidence from the event.
	 * @param string              $panel    Control panel: cpanel|directadmin|other.
	 * @param string              $env      Hosting tier: shared|vps.
	 * @return array<string,mixed> {title, who, steps:string[], commands:string[], risk, rollback, auto}
	 */
	public static function for( string $fix_id, array $evidence = array(), string $panel = 'other', string $env = 'shared' ): array {
		$panel = in_array( $panel, array( 'cpanel', 'directadmin' ), true ) ? $panel : 'other';
		$env   = 'vps' === $env ? 'vps' : 'shared';
		$path  = function ( string $file ) {
			return wp_normalize_path( ABSPATH . $file );
		};

		/**
		 * Server-level remedy text: differs for shared vs vps hosting.
		 * On shared hosting users have no shell/root, so we ask them to
		 * contact the host instead of running commands.
		 *
		 * @param array<string,string> $shared_actions Shared-hosting instructions keyed by step.
		 * @param array<string,string> $vps_actions    VPS instructions keyed by step.
		 * @return string
		 */
		$server_remedy = static function ( array $shared_actions, array $vps_actions ) use ( $env ) {
			return 'shared' === $env ? (string) $shared_actions['step'] : (string) $vps_actions['step'];
		};

		/**
		 * Panel-aware menu names for server-side actions.
		 *
		 * @param string $action Action key.
		 * @return string Human path text.
		 */
		$menu = static function ( string $action ) use ( $panel ) {
			if ( 'directadmin' === $panel ) {
				$menus = array(
					// phpcs:ignore Squiz.PHP.CommentedOutCode.Found -- inline suppress for panel closure.
					'filemanager' => __( 'DirectAdmin → Domain/Subdomain → File Manager', 'farovation-wp-doctor' ),
					'permissions' => __( 'File Manager → select file → Change Permissions', 'farovation-wp-doctor' ),
					'cron'        => __( 'DirectAdmin → Account Manager → Cron Jobs', 'farovation-wp-doctor' ),
					'php'         => __( 'DirectAdmin → Domain → PHP Settings (or php.ini), then Restart PHP', 'farovation-wp-doctor' ),
					'ssl'         => __( 'DirectAdmin → Domain → SSL Certificates', 'farovation-wp-doctor' ),
				);
			} elseif ( 'cpanel' === $panel ) {
				$menus = array(
					// phpcs:ignore Squiz.PHP.CommentedOutCode.Found -- inline suppress for panel closure.
					'filemanager' => __( 'cPanel → File Manager (public_html)', 'farovation-wp-doctor' ),
					'permissions' => __( 'File Manager → right-click file → Change Permissions', 'farovation-wp-doctor' ),
					'cron'        => __( 'cPanel → Advanced → Cron Jobs', 'farovation-wp-doctor' ),
					'php'         => __( 'cPanel → Software → MultiPHP INI Editor, then reload PHP', 'farovation-wp-doctor' ),
					'ssl'         => __( 'cPanel → Security → SSL/TLS Status', 'farovation-wp-doctor' ),
				);
			} else {
				$menus = array(
					'filemanager' => __( 'Hosting file manager (or SFTP/SSH)', 'farovation-wp-doctor' ),
					'permissions' => __( 'Change the file permissions from your hosting file manager or shell.', 'farovation-wp-doctor' ),
					'cron'        => __( 'Hosting cron job area (cPanel/DirectAdmin/host docs)', 'farovation-wp-doctor' ),
					'php'         => __( 'Hosting PHP settings / php.ini, then reload PHP', 'farovation-wp-doctor' ),
					'ssl'         => __( 'Install/renew the SSL certificate from your host.', 'farovation-wp-doctor' ),
				);
			}
			return $menus[ $action ] ?? $action;
		};

		$htaccess = array(
			'who'      => __( 'Plugin auto-fix (low risk) or site admin', 'farovation-wp-doctor' ),
			'steps'    => array(
				__( 'Back up .htaccess before any edit.', 'farovation-wp-doctor' ),
				__( 'Append or correct the rule block.', 'farovation-wp-doctor' ),
				__( 'Reload nothing on Apache; changes apply instantly.', 'farovation-wp-doctor' ),
			),
			'commands' => array(
				'cp ' . $path( '.htaccess' ) . ' ' . $path( '.htaccess.bak' ),
			),
			'risk'     => 'low',
			'rollback' => 'restore .htaccess.bak (or use wp fwd rollback)',
			'auto'     => true,
		);

		switch ( $fix_id ) {
			case 'clean-expired-transients':
				return array(
					'title'    => __( 'Clean expired transients', 'farovation-wp-doctor' ),
					'who'      => __( 'Automatic (low risk) or site admin', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'The plugin backs up all affected wp_options rows to a JSON snapshot.', 'farovation-wp-doctor' ),
						__( 'Run the cleanup, then flush the object cache.', 'farovation-wp-doctor' ),
						__( 'Verify wp_options size in the next daily report.', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						'wp fwd fix ' . (int) ( $evidence['event_id'] ?? 0 ) . ' --apply',
					),
					'risk'     => 'low',
					'rollback' => __( 'Automatic from the Fixes page (Restore from JSON snapshot).', 'farovation-wp-doctor' ),
					'auto'     => true,
				);

			case 'file-permissions':
				return array(
					'title'    => __( 'Restrict sensitive file permissions', 'farovation-wp-doctor' ),
					'who'      => __( 'Plugin auto-fix (low risk) or hosting file manager / shell user', 'farovation-wp-doctor' ),
					'steps'    => array(
						$menu( 'filemanager' ),
						$menu( 'permissions' ) . ' → set config and .htaccess to 644 (or 640).',
						__( 'Keep wp-admin at 755 and wp-config.php at 644 or 640.', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						'chmod 644 ' . $path( 'wp-config.php' ),
						'chmod 644 ' . $path( '.htaccess' ),
						'chmod 755 ' . $path( 'wp-admin' ),
					),
					'risk'     => 'low',
					'rollback' => sprintf(
						/* translators: %s: octal mode. */
						__( 'Original mode is stored; re-apply with chmod %s.', 'farovation-wp-doctor' ),
						'0644'
					),
					'auto'     => true,
				);

			case 'disable-xmlrpc':
				return array(
					'title'    => __( 'Disable XML-RPC', 'farovation-wp-doctor' ),
					'who'      => __( 'Site admin — medium risk', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'The plugin checked for Jetpack/Akismet/payment dependencies. If none, it disables XML-RPC.', 'farovation-wp-doctor' ),
						__( 'Alternative: block only xmlrpc.php with .htaccess from the file manager (or web ruleset).', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						sprintf(
							/* translators: %s: control panel file manager menu path. */
							__( '%s → edit .htaccess skills to add:', 'farovation-wp-doctor' ),
							$menu( 'filemanager' )
						),
						'<Files "xmlrpc.php">',
						'  Require all denied',
						'</Files>',
					),
					'risk'     => 'medium',
					'rollback' => __( 'Toggle off from Fixes page or delete the block.', 'farovation-wp-doctor' ),
					'auto'     => true,
				);

			case 'add-real-cron':
				return array(
					'title'    => __( 'Add a real OS cron for wp-cron', 'farovation-wp-doctor' ),
					'who'      => 'shared' === $env
						? __( 'Shared hosting — host support', 'farovation-wp-doctor' )
						: __( 'Server admin (needs cron access)', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'DISABLE_WP_CRON is already set; an OS scheduler must hit wp-cron.php.', 'farovation-wp-doctor' ),
						$server_remedy(
							array( 'step' => __( 'Shared hosting: most panels cannot schedule OS cron per request. Ask the host to enable wp-cron via their scheduler, or re-enable WP-Cron on visits if they refuse.', 'farovation-wp-doctor' ) ),
							array(
								'step' => sprintf(
																/* translators: %s: control panel cron menu path. */
																__( 'Add the line below via %s.', 'farovation-wp-doctor' ),
																$menu( 'cron' )
															),
							)
						),
					),
					'commands' => 'vps' === $env ? array(
						'*/5 * * * * curl -s -o /dev/null --max-time 120 "' . home_url( '/wp-cron.php' ) . '"',
					) : array(),
					'risk'     => 'low',
					'rollback' => __( 'Remove the line from the cron job list.', 'farovation-wp-doctor' ),
					'auto'     => true,
				);

			case 'bot-rate-limit':
				return array_merge(
					$htaccess,
					array(
						'title'   => __( 'Add a bot rate-limit rule', 'farovation-wp-doctor' ),
						'steps'   => array_merge(
							array( __( 'Partner routes (Torob/Emalls/payment) are always excluded from this rule.', 'farovation-wp-doctor' ) ),
							$htaccess['steps']
						),
					)
				);

			case 'cache-control-static':
				return array_merge(
					$htaccess,
					array(
						'title'   => __( 'Add cache headers for static files', 'farovation-wp-doctor' ),
					)
				);

			case 'undefined-function-fallback':
				return array(
					'title'    => __( 'Add a safe fallback for an undefined function', 'farovation-wp-doctor' ),
					'who'      => __( 'Automatic (low risk); code review recommended', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'The plugin writes a guarded fallback into wp-content/mu-plugins/fwd-fallbacks.', 'farovation-wp-doctor' ),
						__( 'The originating plugin author should ship the real fix; remove the fallback then.', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						'# fallback file: wp-content/mu-plugins/fwd-fallbacks/function-*.php',
					),
					'risk'     => 'low',
					'rollback' => __( 'Automatic from Fixes page (file removed).', 'farovation-wp-doctor' ),
					'auto'     => true,
				);

			case 'php-fpm-settings':
				return array(
					'title'    => __( 'Adjust PHP-FPM worker settings', 'farovation-wp-doctor' ),
					'who'      => 'shared' === $env
						? __( 'Shared hosting — host support only', 'farovation-wp-doctor' )
						: __( 'Server admin — requires approval', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'Increasing pm.max_children is a server-level change and is never inline.', 'farovation-wp-doctor' ),
						$server_remedy(
							array( 'step' => __( 'Shared hosting: PHP-FPM is managed by the host. Open a support ticket asking to raise worker limits / investigate 503s for the PHP version used by this domain.', 'farovation-wp-doctor' ) ),
							array(
								'step' => sprintf(
																/* translators: %s: control panel php settings menu path. */
																__( 'Open %s.', 'farovation-wp-doctor' ),
																$menu( 'php' )
															),
							)
						),
						'vps' === $env
							? __( 'For direct editing: locate the PHP-FPM pool file (DirectAdmin: CustomBuild/php-fpm pools; cPanel: /etc/php/*/fpm/pool.d/*.conf) and edit pm.max_children.', 'farovation-wp-doctor' )
							: '',
						'vps' === $env
							? __( 'Reload or restart PHP-FPM.', 'farovation-wp-doctor' )
							: '',
					),
					'commands' => 'vps' === $env ? array(
						'pm.max_children = 10   # safe starting value',
						'sudo systemctl reload php-fpm   (or restart php-fpm)',
					) : array(),
					'risk'     => 'medium',
					'rollback' => __( 'Restore the previous value recorded in the change log.', 'farovation-wp-doctor' ),
					'auto'     => false,
				);

			case 'opcache-increase':
				return array(
					'title'    => __( 'Increase OPcache memory', 'farovation-wp-doctor' ),
					'who'      => 'shared' === $env
						? __( 'Shared hosting — host support only', 'farovation-wp-doctor' )
						: __( 'Server admin', 'farovation-wp-doctor' ),
					'steps'    => array(
						$server_remedy(
							array( 'step' => __( 'Shared hosting: OPcache values cannot be edited per account. Open a support ticket requesting a higher opcache.memory_consumption / max_accelerated_files for your PHP version.', 'farovation-wp-doctor' ) ),
							array(
								'step' => sprintf(
																/* translators: %s: control panel php settings menu path. */
																__( 'Open %s.', 'farovation-wp-doctor' ),
																$menu( 'php' )
															),
							)
						),
						'vps' === $env
							? __( 'Raise opcache.memory_consumption and opcache.max_accelerated_files, then restart PHP-FPM.', 'farovation-wp-doctor' )
							: __( 'After the host applies the change, run the scan again to confirm the numbers improved.', 'farovation-wp-doctor' ),
					),
					'commands' => 'vps' === $env ? array(
						'opcache.memory_consumption = 256',
						'opcache.max_accelerated_files = 20000',
						'sudo systemctl reload php-fpm',
					) : array(),
					'risk'     => 'low',
					'rollback' => __( 'Restore the previous values from the php.ini backup.', 'farovation-wp-doctor' ),
					'auto'     => false,
				);
		}

		return array(
			'title'    => __( 'No guided auto-fix', 'farovation-wp-doctor' ),
			'who'      => __( 'Site admin', 'farovation-wp-doctor' ),
			'steps'    => array( __( 'Review the evidence and apply the recommended action manually.', 'farovation-wp-doctor' ) ),
			'commands' => array(),
			'risk'     => isset( $evidence['risk'] ) ? (string) $evidence['risk'] : 'low',
			'rollback' => __( 'Reversible in the Fixes page if the change went through the plugin.', 'farovation-wp-doctor' ),
			'auto'     => false,
		);
	}
}
