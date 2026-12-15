<?php
/**
 * Compatibility helpers: PHP and WordPress version gates plus safe availability
 * helpers shared across the plugin.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Support;

/**
 * Compatibility and environment helpers.
 */
final class Compat {

	/**
	 * Minimum PHP version.
	 */
	const MIN_PHP = '7.4';

	/**
	 * Minimum WordPress version.
	 */
	const MIN_WP = '6.4';

	/**
	 * Whether the current PHP version is supported.
	 *
	 * @return bool
	 */
	public static function is_php_supported(): bool {
		return version_compare( PHP_VERSION, self::MIN_PHP, '>=' );
	}

	/**
	 * Whether the current WordPress version is supported.
	 *
	 * @return bool
	 */
	public static function is_wordpress_supported(): bool {
		if ( ! function_exists( 'get_bloginfo' ) ) {
			return true; // During bootstrap before WP is loaded.
		}
		return version_compare( (string) get_bloginfo( 'version' ), self::MIN_WP, '>=' );
	}

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce', false );
	}

	/**
	 * Whether OPcache is available on this PHP installation.
	 *
	 * @return bool
	 */
	public static function is_opcache_available(): bool {
		return function_exists( 'opcache_get_status' );
	}

	/**
	 * Whether the plugin runs on a WordPress multisite network.
	 *
	 * @return bool
	 */
	public static function is_multisite(): bool {
		return function_exists( 'is_multisite' ) && is_multisite();
	}

	/**
	 * Current WordPress major version string, e.g. "6.4".
	 *
	 * @return string
	 */
	public static function wordpress_version(): string {
		if ( ! function_exists( 'get_bloginfo' ) ) {
			return '';
		}
		return (string) get_bloginfo( 'version' );
	}
}
