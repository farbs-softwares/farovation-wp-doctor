<?php
/**
 * Convenience helpers shared by scanners.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Trait with small, test-friendly helpers used by all scanners.
 */
trait ScannerHelpers {

	/**
	 * Cache of option lookups for this scan run.
	 *
	 * @var array<string,mixed>
	 */
	private $fwd_option_cache = array();

	/**
	 * Cached site db size in bytes (if computed).
	 *
	 * @var int|null
	 */
	private $cached_db_size = null;

	/**
	 * Cached autoload length.
	 *
	 * @var int|null
	 */
	private $cached_autoload_length = null;

	/**
	 * Get an option once per scan.
	 *
	 * @param string $option Option name.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	private function option( string $option, $default = null ) {
		if ( ! array_key_exists( $option, $this->fwd_option_cache ) ) {
			$this->fwd_option_cache[ $option ] = get_option( $option, $default );
		}
		return $this->fwd_option_cache[ $option ];
	}

	/**
	 * Total size in bytes of all autoload options.
	 *
	 * @param ScanContext $context Context.
	 * @return int
	 */
	private function autoload_length( ScanContext $context ): int {
		if ( null !== $this->cached_autoload_length ) {
			return $this->cached_autoload_length;
		}

		global $wpdb;
		$length = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload = %s",
				'yes'
			)
		);

		$this->cached_autoload_length = $length;
		return $length;
	}

	/**
	 * Approximate total size of all database tables in bytes.
	 *
	 * @param ScanContext $context Context.
	 * @return int
	 */
	private function site_db_size_in_bytes( ScanContext $context ): int {
		if ( null !== $this->cached_db_size ) {
			return $this->cached_db_size;
		}
		global $wpdb;

		$size = (int) $wpdb->get_var(
			'SELECT SUM(data_length + index_length) FROM information_schema.TABLES
			 WHERE table_schema = DATABASE()'
		);

		$this->cached_db_size = $size;
		return $size;
	}

	/**
	 * Detect the responsible plugin for an error line, best-effort.
	 *
	 * @param string $file Absolute file path.
	 * @return string
	 */
	private function plugin_from_file( string $file ): string {
		$plugins = wp_get_active_and_valid_plugins();
		foreach ( $plugins as $plugin_file ) {
			$dir = dirname( $plugin_file );
			if ( '' !== $dir && 0 === strpos( $file, trailingslashit( $dir ) ) ) {
				return plugin_basename( $plugin_file );
			}
		}
		return '';
	}

	/**
	 * Extract a google-analytics style event type from a finding type.
	 *
	 * @param string $type Full type string with category/slug.
	 * @return string
	 */
	private function category_of_type( string $type ): string {
		return strtok( $type, '/' ) ?: $type;
	}

	/**
	 * Simple mb-safe truncation helper.
	 *
	 * @param string $value Value.
	 * @param int    $max   Max length.
	 * @return string
	 */
	private function truncate( string $value, int $max = 200 ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $max );
		}
		return substr( $value, 0, $max );
	}
}
