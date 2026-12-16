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
						__( 'Only act when the permissions are wider than 640/644 (group/other write, e.g. 664, 666, 775). On DirectAdmin/cPanel where PHP runs as the file owner, 644 owned by your account is normal and safe — no change is needed.', 'farovation-wp-doctor' ),
						$menu( 'filemanager' ),
						$menu( 'permissions' ) . ' → set wp-config.php to 640 (or 644) and .htaccess to 644.',
						__( 'Keep directories such as wp-admin at 755 (owner write only).', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						'chmod 640 ' . $path( 'wp-config.php' ),
						'chmod 644 ' . $path( '.htaccess' ),
						'chmod 755 ' . $path( 'wp-admin' ),
					),
					'risk'     => 'low',
					'rollback' => __( 'The original mode is saved in the change record; restore it with chmod <old_mode> from the Fixes page or use Rollback.', 'farovation-wp-doctor' ),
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
							__( '%s → edit .htaccess and add:', 'farovation-wp-doctor' ),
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
					'title'    => __( 'Relieve OPcache pressure without adding RAM', 'farovation-wp-doctor' ),
					'who'      => __( 'Site admin (free steps first); server admin only for the last step', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( '1) Reclaim the full segment now: restart PHP (PHP-FPM) from the panel — this clears wasted entries and gives an immediate clean start with no extra resources.', 'farovation-wp-doctor' ),
						__( '2) Reduce the number of PHP files that must fit in OPcache: deactivate and delete plugins/themes you do not use (each active plugin loads its PHP files on requests).', 'farovation-wp-doctor' ),
						__( '3) Stop file churn so cached files are not recompiled: on production set opcache.validate_timestamps=0 (or opcache.revalidate_freq=60) and restart PHP only after deployments. Avoid deploy scripts that call opcache_reset() on every request.', 'farovation-wp-doctor' ),
						__( '4) If disk space is available, enable the disk spill file cache (opcache.file_cache=/tmp/opcache). Evicted scripts are then read from disk instead of being recompiled — this raises the hit rate without more RAM.', 'farovation-wp-doctor' ),
						__( '5) Only if the segment is still full after trimming: raise opcache.memory_consumption / opcache.max_accelerated_files. This is optional and not required for the steps above.', 'farovation-wp-doctor' ),
					),
					'commands' => 'vps' === $env ? array(
						'; php.ini production tuning — no extra memory required:',
						'opcache.validate_timestamps = 0',
						'opcache.revalidate_freq = 60',
						'opcache.file_cache = /tmp/opcache',
						'# then restart PHP-FPM to apply and reclaim the full segment:',
						'sudo systemctl reload php-fpm',
					) : array(),
					'risk'     => 'low',
					'rollback' => __( 'Remove the added php.ini lines and restart PHP; nothing is changed inside WordPress.', 'farovation-wp-doctor' ),
					'auto'     => false,
				);

			case 'slow-route':
				$route   = (string) ( $evidence['route'] ?? '' );
				$avg_ms  = (int) ( $evidence['avg_ms'] ?? 0 );
				$queries = (int) ( $evidence['avg_queries'] ?? 0 );
				$steps   = array();
				$steps[] = sprintf(
					/* translators: 1: average milliseconds, 2: queries, 3: route. */
					__( 'Average %1$s ms with about %2$s database queries per request for %3$s. A high query count is fixed by reducing work — not by adding server resources.', 'farovation-wp-doctor' ),
					number_format_i18n( $avg_ms ),
					number_format_i18n( $queries ),
					$route
				);
				if ( $queries >= 150 ) {
					$steps[] = __( 'Reduce queries: open the page with Query Monitor (or the plugin Metrics page) and find which plugin/theme issues the hundreds of queries; disable or replace it, and enable a persistent object cache (Redis/Memcached on the same server) if it is available.', 'farovation-wp-doctor' );
				}
				$steps[] = __( 'Add page caching so most visits never run PHP/WordPress at all: use LiteSpeed Cache on LiteSpeed, or a disk page cache (WP Super Cache / W3 Total Cache) on Apache/Nginx. This uses the existing disk and is free.', 'farovation-wp-doctor' );
				$steps[] = __( 'Trim wp_options autoload: expired transients and unused plugin options are loaded on every request. Run the clean-expired-transients fix and deactivate unused plugins.', 'farovation-wp-doctor' );
				if ( preg_match( '#^/(SDK|wp-|xmlrpc|cgi-bin|\.env|wp-content/plugins)#i', $route ) ) {
					$steps[] = sprintf(
						/* translators: %s: route. */
						__( '%s is not a normal store page — it is likely a bot/probe hitting WordPress directly. Do not throw resources at it: rate-limit or block bots (the plugin has a bot rate-limit .htaccess fix) and return early for unknown paths.', 'farovation-wp-doctor' ),
						$route
					);
				}
				if ( preg_match( '#(^|/)ads\.txt$#i', $route ) ) {
					$steps[] = __( 'ads.txt should be a static file served by the web server, not generated by WordPress. Upload a plain ads.txt to the site root so it no longer runs PHP or queries the database.', 'farovation-wp-doctor' );
				}
				if ( preg_match( '#^/brand/|^/product-category/|^/shop/#', $route ) ) {
					$steps[] = __( 'Brand/product archives: enable caching for term archives, lower posts_per_page or use a lighter product grid, and check that brand/product filters do not recalculate counts on every load.', 'farovation-wp-doctor' );
				}
				$steps[] = __( 'Re-run the scan after the change to confirm the average milliseconds dropped below the threshold.', 'farovation-wp-doctor' );
				return array(
					'title'    => __( 'Speed up a slow route without adding resources', 'farovation-wp-doctor' ),
					'who'      => __( 'Site admin / store manager', 'farovation-wp-doctor' ),
					'steps'    => $steps,
					'commands' => array(),
					'risk'     => 'low',
					'rollback' => __( 'Deactivate the cache/optimization plugin you added to revert.', 'farovation-wp-doctor' ),
					'auto'     => false,
				);

			case 'cron-overdue':
				return array(
					'title'    => __( 'Clear overdue WP-Cron events', 'farovation-wp-doctor' ),
					'who'      => __( 'Site admin (free steps); server admin only if WP-Cron is disabled', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'WP-Cron only runs when a visit arrives. Trigger it once by loading the site or by running "wp cron event run --due-now", then re-scan.', 'farovation-wp-doctor' ),
						__( 'If events stay overdue: list them with "wp cron event list --fields=hook,next_run_relative,recurrence" and unschedule the hook that keeps failing or running long.', 'farovation-wp-doctor' ),
						__( 'Long-running or fatally failing hooks (e.g. a backup plugin) block all other events. Disable that plugin temporarily or move it to a real cron job.', 'farovation-wp-doctor' ),
						__( 'No extra resources are needed: this is usually a stuck hook, not a capacity problem.', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						'wp cron event run --due-now',
						'wp cron event list --fields=hook,next_run_relative,recurrence',
					),
					'risk'     => 'low',
					'rollback' => __( 'No change is made by the plugin; rescheduling the hook restores it.', 'farovation-wp-doctor' ),
					'auto'     => false,
				);

			case 'disable-file-edit':
				return array(
					'title'    => __( 'Disable theme/plugin file editing from wp-admin', 'farovation-wp-doctor' ),
					'who'      => __( 'Site admin — one line in wp-config.php', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'Back up wp-config.php first (file manager copy).', 'farovation-wp-doctor' ),
						sprintf(
							/* translators: %s: control panel file manager menu path. */
							__( 'Open %s.', 'farovation-wp-doctor' ),
							$menu( 'filemanager' )
						),
						__( 'Add this line above "/* That\'s all, stop editing! */": define( \'DISALLOW_FILE_EDIT\', true );', 'farovation-wp-doctor' ),
						__( 'The Appearance → Theme File Editor / Plugin File Editor menus disappear; files stay intact and can still be updated via the panel or SFTP.', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						"define( 'DISALLOW_FILE_EDIT', true );",
						'wp config set DISALLOW_FILE_EDIT true --raw',
					),
					'risk'     => 'low',
					'rollback' => __( 'Remove the line from wp-config.php (or run wp config delete DISALLOW_FILE_EDIT).', 'farovation-wp-doctor' ),
					'auto'     => false,
				);

			case 'htaccess-consolidate':
				return array(
					'title'    => __( 'Consolidate duplicate RewriteEngine directives', 'farovation-wp-doctor' ),
					'who'      => __( 'Site admin', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'Back up .htaccess first (copy it in the file manager or use the cp command below).', 'farovation-wp-doctor' ),
						sprintf(
							/* translators: %s: control panel file manager menu path. */
							__( 'Open .htaccess in %s and look at the "RewriteEngine On" lines. RewriteEngine is global for the directory — only one line is needed.', 'farovation-wp-doctor' ),
							$menu( 'filemanager' )
						),
						__( 'Keep one "RewriteEngine On" at the top (inside the "# BEGIN WordPress" block if it is already there) and delete the duplicate lines. Do not delete RewriteCond/RewriteRule lines that belong to a plugin or cache rule set.', 'farovation-wp-doctor' ),
						__( 'If a plugin block (LiteSpeed Cache, Really Simple SSL, Rank Math, security plugin) is re-adding the duplicate, turn off that plugin\'s "write to .htaccess" option instead of editing its block manually.', 'farovation-wp-doctor' ),
						__( 'Reload the home page and a pretty permalink to confirm the site still works.', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						'cp ' . $path( '.htaccess' ) . ' ' . $path( '.htaccess.bak' ),
					),
					'risk'     => 'medium',
					'rollback' => __( 'Restore .htaccess.bak from the file manager (copy it back to .htaccess).', 'farovation-wp-doctor' ),
					'auto'     => false,
				);

			case 'htaccess-fix':
				return array(
					'title'    => __( 'Review and correct the flagged .htaccess rule', 'farovation-wp-doctor' ),
					'who'      => __( 'Site admin', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'Back up .htaccess first (copy it in the file manager).', 'farovation-wp-doctor' ),
						__( 'Open .htaccess via the file manager and locate the rule named in the title/evidence.', 'farovation-wp-doctor' ),
						__( 'Remove or correct the flagged rule, or disable the plugin option that wrote it (cache / redirect / security plugins). Never block partner routes (Torob, Emalls, payment) or the REST API used by them.', 'farovation-wp-doctor' ),
						__( 'Reload a page and a product URL to verify the site still works.', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						'cp ' . $path( '.htaccess' ) . ' ' . $path( '.htaccess.bak' ),
					),
					'risk'     => 'medium',
					'rollback' => __( 'Restore .htaccess.bak from the file manager.', 'farovation-wp-doctor' ),
					'auto'     => false,
				);

			case 'woocommerce-hpos':
				return array(
					'title'    => __( 'WooCommerce order storage (HPOS)', 'farovation-wp-doctor' ),
					'who'      => __( 'Site admin / store manager', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'If HPOS is already active: nothing to do — this is an informational finding and does not need any resources.', 'farovation-wp-doctor' ),
						__( 'If orders use the legacy post storage: this is optional. HPOS stores orders in dedicated tables and is faster, but migrate only after a full database backup and only when payment/subscription plugins declare HPOS compatibility (WooCommerce → Settings → Advanced → Features).', 'farovation-wp-doctor' ),
					),
					'commands' => array(),
					'risk'     => 'medium',
					'rollback' => __( 'Switch compatibility mode back from WooCommerce → Settings → Advanced → Features; orders remain in the legacy tables during sync.', 'farovation-wp-doctor' ),
					'auto'     => false,
				);
		}

		return array(
			'title'    => __( 'No guided auto-fix', 'farovation-wp-doctor' ),
			'who'      => __( 'Site admin', 'farovation-wp-doctor' ),
			'steps'    => array(
				__( 'Review the evidence above and apply the recommended action manually.', 'farovation-wp-doctor' ),
				__( 'Most findings can be fixed without adding server resources: clean up unused plugins/themes/data, enable page or object caching, and apply the configuration step shown in the evidence.', 'farovation-wp-doctor' ),
			),
			'commands' => array(),
			'risk'     => isset( $evidence['risk'] ) ? (string) $evidence['risk'] : 'low',
			'rollback' => __( 'Reversible in the Fixes page if the change went through the plugin.', 'farovation-wp-doctor' ),
			'auto'     => false,
		);
	}
}
