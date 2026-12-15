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
	 * @return array<string,mixed> {title, who, steps:string[], commands:string[], risk, rollback, auto}
	 */
	public static function for( string $fix_id, array $evidence = array() ): array {
		$path = function ( string $file ) {
			return wp_normalize_path( ABSPATH . $file );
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
					'who'      => __( 'Plugin auto-fix (low risk) or hosting File Manager / shell user', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'Ensure wp-config.php and .htaccess are no longer group/world-writable.', 'farovation-wp-doctor' ),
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
						__( 'Alternative: block only xmlrpc.php with an .htaccess / web ruleset.', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						'# .htaccess',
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
					'who'      => __( 'Server admin (needs crontab access)', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'DISABLE_WP_CRON is already set; an OS scheduler must hit wp-cron.php.', 'farovation-wp-doctor' ),
						__( 'Add the line below via `crontab -e` (or cPanel Cron Jobs / DirectAdmin Cron Jobs).', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						'*/5 * * * * curl -s -o /dev/null --max-time 120 "' . home_url( '/wp-cron.php' ) . '"',
					),
					'risk'     => 'low',
					'rollback' => __( 'Remove the line from the crontab.', 'farovation-wp-doctor' ),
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
					'who'      => __( 'Server admin — requires approval', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'Increasing pm.max_children is a server-level change and is never inline.', 'farovation-wp-doctor' ),
						__( 'Get the host PHP pool file (e.g. /usr/local/lsws/… or /etc/php/*/fpm/pool.d/*.conf).', 'farovation-wp-doctor' ),
						__( 'Edit pm.max_children then reload php-fpm.', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						'pm.max_children = 10   # safe starting value',
						'sudo systemctl reload php-fpm   (or restart php-fpm)',
					),
					'risk'     => 'medium',
					'rollback' => __( 'Restore the previous value recorded in the change log.', 'farovation-wp-doctor' ),
					'auto'     => false,
				);

			case 'opcache-increase':
				return array(
					'title'    => __( 'Increase OPcache memory', 'farovation-wp-doctor' ),
					'who'      => __( 'Server admin', 'farovation-wp-doctor' ),
					'steps'    => array(
						__( 'Open the PHP configuration for this pool (DirectAdmin: PHP Settings, cPanel: MultiPHP INI Editor, or php.ini).', 'farovation-wp-doctor' ),
						__( 'Raise opcache.memory_consumption and opcache.max_accelerated_files.', 'farovation-wp-doctor' ),
						__( 'Restart PHP-FPM and re-run the scan; the OPcache events update on the next check.', 'farovation-wp-doctor' ),
					),
					'commands' => array(
						'opcache.memory_consumption = 256',
						'opcache.max_accelerated_files = 20000',
						'sudo systemctl reload php-fpm',
					),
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
