<?php
/**
 * .htaccess scanner.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Analytically inspects the .htaccess file (when present) for dangerous or
 * interfering rules. Never edits anything; edits happen only through the Fixes
 * engine after backup and validation.
 */
final class HtaccessScanner implements Scanner {

	const HTACCESS = '.htaccess';

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'htaccess';
	}

	/**
	 * {@inheritDoc}
	 */
	public function run( ScanContext $context ): array {
		$file = ABSPATH . self::HTACCESS;

		if ( ! file_exists( $file ) ) {
			// Nginx setup or Apache without one—informational only.
			return array(
				new ScanFinding(
					'htaccess/missing',
					'info',
					array( 'server' => $this->server_software() ),
					__( 'No .htaccess file found', 'farovation-wp-doctor' ),
					__( 'WordPress typically creates .htaccess for permalinks on Apache/LiteSpeed. Not an issue on Nginx.', 'farovation-wp-doctor' ),
					array( 'server_software' => $this->server_software() ),
					array( 'action' => 'none', 'risk' => 'none' )
				),
			);
		}

		$content = (string) @file_get_contents( $file );
		if ( '' === $content ) {
			return array();
		}

		$findings = array();
		$findings = array_merge( $findings, $this->check_duplicates( $content, $file ) );
		$findings = array_merge( $findings, $this->check_rewrite_loops( $content, $file ) );
		$findings = array_merge( $findings, $this->check_blocked_bots( $content, $file ) );
		$findings = array_merge( $findings, $this->check_blocked_api( $content, $file ) );
		$findings = array_merge( $findings, $this->check_litespeed_on_apache( $content, $file ) );

		return $findings;
	}

	/**
	 * Server software name (best effort from SERVER_SOFTWARE).
	 *
	 * @return string
	 */
	private function server_software(): string {
		$server = strtolower( (string) ( $_SERVER['SERVER_SOFTWARE'] ?? '' ) );
		if ( false !== strpos( $server, 'nginx' ) ) {
			return 'nginx';
		}
		if ( false !== strpos( $server, 'litespeed' ) ) {
			return 'litespeed';
		}
		return 'apache';
	}

	/**
	 * Duplicate RewriteEngine / WP blocks.
	 *
	 * @param string $content File content.
	 * @param string $file    File path.
	 * @return ScanFinding[]
	 */
	private function check_duplicates( string $content, string $file ): array {
		$findings = array();

		$rewrite_count = substr_count( strtolower( $content ), 'rewriteengine' );
		if ( $rewrite_count > 1 ) {
			$findings[] = new ScanFinding(
				'htaccess/duplicate_rewriteengine',
				'medium',
				array( 'count' => $rewrite_count ),
				__( 'Duplicate RewriteEngine directives in .htaccess', 'farovation-wp-doctor' ),
				__( 'Multiple RewriteEngine On lines can cause unexpected redirect or breaking of rules. Consolidate to one block.', 'farovation-wp-doctor' ),
				array( 'rewriteengine_count' => $rewrite_count ),
				array(
					'action' => 'consolidate-htaccess',
					'risk'   => 'medium',
					'fix'    => 'htaccess-fix',
					'guide'  => 'htaccess-consolidate',
				)
			);
		}

		// Duplicate "# BEGIN WordPress" is common and mostly harmless but noisy.
		$wp_blocks = substr_count( $content, '# BEGIN WordPress' );
		if ( $wp_blocks > 1 ) {
			$findings[] = new ScanFinding(
				'htaccess/duplicate_wp_block',
				'low',
				array( 'count' => $wp_blocks ),
				__( 'WordPress rewrite block appears multiple times', 'farovation-wp-doctor' ),
				__( 'There are multiple "# BEGIN WordPress" sections. Duplicate rules can cause odd 404s after permalink changes.', 'farovation-wp-doctor' ),
				array( 'wp_block_count' => $wp_blocks ),
				array(
					'action' => 'consolidate-htaccess',
					'risk'   => 'low',
					'fix'    => 'htaccess-fix',
				)
			);
		}

		// Duplicate cache blocks.
		$cache_blocks = preg_match_all( '/#\s*BEGIN\s*(LiteSpeed|WordPress|W3TC|WPCACHE)/', $content ) ?: 0;
		if ( $cache_blocks > 3 ) {
			$findings[] = new ScanFinding(
				'htaccess/duplicate_cache_blocks',
				'low',
				array( 'count' => $cache_blocks ),
				__( 'Multiple cache marker blocks in .htaccess', 'farovation-wp-doctor' ),
				__( 'Many cache blocks (LiteSpeed/W3TC/WP Super Cache) can conflict. Keep a single active caching layer.', 'farovation-wp-doctor' ),
				array( 'cache_block_count' => $cache_blocks ),
				array( 'action' => 'review-cache-layers', 'risk' => 'low' )
			);
		}

		return $findings;
	}

	/**
	 * Rewrite loops (R=302/301 to self, missing L flags).
	 *
	 * @param string $content Content.
	 * @param string $file    File.
	 * @return ScanFinding[]
	 */
	private function check_rewrite_loops( string $content, string $file ): array {
		$findings = array();

		if ( 1 === preg_match( '/RewriteRule\s+\^?\$?\s+.*\/\/.*\/.*\/.*/i', $content )
			|| 1 === preg_match( '/RewriteRule\s+\.\*\s+\.\*\.\*/i', $content ) ) {
			$findings[] = new ScanFinding(
				'htaccess/possible_rewrite_loop',
				'high',
				array( 'pattern' => 'catch-all-self-redirect' ),
				__( 'Possible rewrite loop in .htaccess', 'farovation-wp-doctor' ),
				__( 'A catch-all rewrite to the same host is present. This pattern commonly causes endless redirects (ERR_TOO_MANY_REDIRECTS).', 'farovation-wp-doctor' ),
				array( 'pattern' => 'catch-all-self-redirect' ),
				array(
					'action' => 'fix-rewrite-rule',
					'risk'   => 'high',
					'fix'    => 'htaccess-fix',
				)
			);
		}

		return $findings;
	}

	/**
	 * Bots blocked or Googlebot blocked.
	 *
	 * @param string $content Content.
	 * @param string $file    File.
	 * @return ScanFinding[]
	 */
	private function check_blocked_bots( string $content, string $file ): array {
			// Match either Apache "User-Agent" header references or the
			// RewriteCond-style HTTP_USER_AGENT variable.
			$has_bot_cond = 1 === preg_match( '/(User-Agent\s*[:=]|HTTP_USER_AGENT).*(Googlebot|Bingbot)/i', $content );
			if ( $has_bot_cond && 1 === preg_match( '/Deny\s+from\s+all|\[F\]/i', $content ) ) {
			return array(
				new ScanFinding(
					'htaccess/search_bots_blocked',
					'high',
					array( 'blocked' => 'googlebot|bingbot' ),
					__( 'Search engines may be blocked in .htaccess', 'farovation-wp-doctor' ),
					__( 'A User-Agent block for Googlebot/Bingbot with "Deny from all" appears. This hides the store from search engines.', 'farovation-wp-doctor' ),
					array( 'blocked' => 'googlebot|bingbot' ),
					array(
						'action' => 'remove-bot-block-rule',
						'risk'   => 'high',
						'fix'    => 'htaccess-fix',
					)
				),
			);
		}
		return array();
	}

	/**
	 * API / torob blocking misconfigurations.
	 *
	 * @param string $content Content.
	 * @param string $file    File.
	 * @return ScanFinding[]
	 */
	private function check_blocked_api( string $content, string $file ): array {
		$findings = array();

		// Blocking /wp-json routes entirely is dangerous (WooCommerce store API).
		if ( 1 === preg_match( '/RewriteRule\s+\^wp-json\s+-\s+\[F/i', $content ) ) {
			$findings[] = new ScanFinding(
				'htaccess/wpjson_blocked',
				'high',
				array( 'route' => '/wp-json' ),
				__( 'The REST API is blocked in .htaccess', 'farovation-wp-doctor' ),
				__( 'Rules forcing 403 on all /wp-json requests break WooCommerce store API, AJAX plugins and payment callbacks.', 'farovation-wp-doctor' ),
				array( 'route' => '/wp-json' ),
				array(
					'action' => 'refine-rest-block',
					'risk'   => 'high',
					'fix'    => 'htaccess-fix',
					'note'   => __( 'Protect specific routes; never block the whole namespace.', 'farovation-wp-doctor' ),
				)
			);
		}

		// Blocking the torob product path is also a supported-services concern.
				if ( 1 === preg_match( '/(wcpe\/v1\/products|torob-api\/v1)/i', $content )
					&& 1 === preg_match( '/\[F\]/i', $content ) ) {
			$findings[] = new ScanFinding(
				'htaccess/torob_api_blocked',
				'high',
				array( 'route' => 'wcpe/v1/products|torob-api/v1' ),
				__( 'Torob affiliate API appears blocked', 'farovation-wp-doctor' ),
				__( 'A 403 rule targets the Torob/affiliate product API. These routes must remain reachable for valid partners.', 'farovation-wp-doctor' ),
				array( 'protected_routes' => array( '/wcpe/v1/products', '/torob-api/v1/' ) ),
				array(
					'action' => 'remove-torob-block',
					'risk'   => 'high',
					'fix'    => 'htaccess-fix',
				)
			);
		}

		return $findings;
	}

	/**
	 * LiteSpeed directives on Apache without LiteSpeed server.
	 *
	 * @param string $content Content.
	 * @param string $file    File.
	 * @return ScanFinding[]
	 */
	private function check_litespeed_on_apache( string $content, string $file ): array {
		if ( 'apache' !== $this->server_software() ) {
			return array();
		}
		if ( 1 === preg_match( '/#\s*BEGIN\s*LiteSpeed/i', $content ) ) {
			return array(
				new ScanFinding(
					'htaccess/litespeed_rules_on_apache',
					'low',
					array( 'server' => 'apache' ),
					__( 'LiteSpeed cache rules in .htaccess on Apache', 'farovation-wp-doctor' ),
					__( 'LiteSpeed cache directives are present but the server appears to be Apache (or LiteSpeed serving .htaccess compatibly). Incompatible rules can be ignored harmlessly or cause 500s.', 'farovation-wp-doctor' ),
					array( 'server_software' => $this->server_software() ),
					array(
						'action' => 'verify-htaccess-server',
						'risk'   => 'low',
						'note'   => __( 'LiteSpeed may still run behind Apache-compatible .htaccess; verify with the host.', 'farovation-wp-doctor' ),
					)
				),
			);
		}
		return array();
	}
}
