<?php
/**
 * Minimal WordPress shims for running unit tests without WP core.
 *
 * ONLY for isolated unit tests where WP is not loaded. It defines the
 * functions the plugin touches so types can be exercised. It explicitly does
 * NOT pretend to be a full WordPress installation.
 *
 * @package Farovation_WpDoctor
 */

// phpcs:disable Squiz.Commenting.FunctionComment.Missing, WordPress.NamingConventions

if ( ! function_exists( 'esc_html__' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $text Text.
	 * @param string $domain Domain.
	 * @return string
	 */
	function esc_html__( $text, $domain = 'default' ) {
		return (string) $text;
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $text Text.
	 * @param string $domain Domain.
	 * @return string
	 */
	function __( $text, $domain = 'default' ) {
		return (string) $text;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * Shim — allows the value through.
	 *
	 * @param string $tag  Tag.
	 * @param mixed  $value Value.
	 * @param mixed  ...$args Args.
	 * @return mixed
	 */
	function apply_filters( $tag, $value, ...$args ) {
		return $value;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $tag Tag.
	 * @param mixed  $fn  Callback.
	 * @param int    $priority Priority.
	 * @param int    $args Args.
	 * @return void
	 */
	function add_action( $tag, $fn, $priority = 10, $args = 1 ) {
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $tag Tag.
	 * @param mixed  $fn  Callback.
	 * @param int    $priority Priority.
	 * @param int    $args Args.
	 * @return void
	 */
	function add_filter( $tag, $fn, $priority = 10, $args = 1 ) {
	}
}

if ( ! function_exists( 'wp_salt' ) ) {
	/**
	 * Shim — stable salt for tests.
	 *
	 * @param string $scheme Scheme.
	 * @return string
	 */
	function wp_salt( $scheme = 'auth' ) {
		return 'test-salt-' . (string) $scheme;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * Shim.
	 *
	 * @param mixed $data Data.
	 * @param int   $options Options.
	 * @param int   $depth Depth.
	 * @return string|false
	 */
	function wp_json_encode( $data, $options = 0, $depth = 512 ) {
		return json_encode( $data, $options, $depth );
	}
}

if ( ! function_exists( 'current_time' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $type Type.
	 * @param bool   $gmt  Gmt.
	 * @return string|int
	 */
	function current_time( $type = 'mysql', $gmt = false ) {
		if ( 'timestamp' === $type ) {
			return time();
		}
		return gmdate( 'Y-m-d H:i:s' );
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * Shim — reads from a test array.
	 *
	 * @param string $option Option.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	function get_option( $option, $default = false ) {
		global $fwd_test_options;
		return isset( $GLOBALS['fwd_test_options'][ $option ] ) ? $GLOBALS['fwd_test_options'][ $option ] : $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $option Option.
	 * @param mixed  $value Value.
	 * @param bool   $autoload Autoload.
	 * @return bool
	 */
	function update_option( $option, $value, $autoload = null ) {
		$GLOBALS['fwd_test_options'][ $option ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $option Option.
	 * @return bool
	 */
	function delete_option( $option ) {
		unset( $GLOBALS['fwd_test_options'][ $option ] );
		return true;
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $url URL.
	 * @param int    $component Component.
	 * @return mixed
	 */
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}

if ( ! function_exists( 'home_url' ) ) {
	/**
	 * Shim.
	 *
	 * @return string
	 */
	function home_url() {
		return 'https://example.test';
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	function sanitize_key( $key ) {
		return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $key ) );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $str String.
	 * @return string
	 */
	function sanitize_text_field( $str ) {
		return trim( (string) $str );
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $str String.
	 * @return string
	 */
	function sanitize_textarea_field( $str ) {
		return trim( (string) $str );
	}
}

if ( ! function_exists( 'wp_normalize_path' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	function wp_normalize_path( $path ) {
		return str_replace( '\\', '/', (string) $path );
	}
}

if ( ! function_exists( 'sanitize_file_name' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	function sanitize_file_name( $name ) {
		$name = preg_replace( '/[^a-zA-Z0-9_\-\.]/', '-', (string) $name );
		return trim( $name ?: 'file', '-' );
	}
}

if ( ! function_exists( 'number_format_i18n' ) ) {
	/**
	 * Shim.
	 *
	 * @param int    $number Number.
	 * @param int    $decimals Decimals.
	 * @return string
	 */
	function number_format_i18n( $number, $decimals = 0 ) {
		return number_format( $number, $decimals );
	}
}

if ( ! function_exists( 'size_format' ) ) {
	/**
	 * Shim.
	 *
	 * @param int|float $bytes Bytes.
	 * @return string
	 */
	function size_format( $bytes ) {
		return round( (float) $bytes / 1048576, 1 ) . ' MB';
	}
}

if ( ! function_exists( 'get_bloginfo' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $show Show.
	 * @return string
	 */
	function get_bloginfo( $show = 'version' ) {
		if ( 'version' === $show ) {
			return '6.7.2';
		}
		if ( 'url' === $show ) {
			return 'https://example.test';
		}
		return '';
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * Shim.
	 *
	 * @return bool
	 */
	function current_user_can() {
		return true;
	}
}

if ( ! function_exists( 'is_multisite' ) ) {
	/**
	 * Shim.
	 *
	 * @return bool
	 */
	function is_multisite() {
		return false;
	}
}

if ( ! function_exists( 'wp_doing_cron' ) ) {
	/**
	 * Shim.
	 *
	 * @return bool
	 */
	function wp_doing_cron() {
		return false;
	}
}

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
	define( 'WEEK_IN_SECONDS', 604800 );
}
if ( ! defined( 'MONTH_IN_SECONDS' ) ) {
	define( 'MONTH_IN_SECONDS', 2592000 );
}

if ( ! function_exists( 'plugin_dir_path' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $file File.
	 * @return string
	 */
	function plugin_dir_path( $file ) {
		return trailingslashit( dirname( (string) $file ) );
	}
}

if ( ! function_exists( 'plugin_dir_url' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $file File.
	 * @return string
	 */
	function plugin_dir_url( $file ) {
		return 'https://example.test/wp-content/plugins/' . basename( dirname( (string) $file ) ) . '/';
	}
}

if ( ! function_exists( 'trailingslashit' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	function trailingslashit( $value ) {
		return rtrim( (string) $value, '/\\' ) . '/';
	}
}

if ( ! function_exists( 'untrailingslashit' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	function untrailingslashit( $value ) {
		return rtrim( (string) $value, '/\\' );
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * Shim.
	 *
	 * @param int|string $int Integer.
	 * @return int
	 */
	function absint( $int ) {
		return abs( (int) $int );
	}
}

if ( ! function_exists( 'wp_upload_dir' ) ) {
	/**
	 * Shim.
	 *
	 * @return array{basedir:string,baseurl:string}
	 */
	function wp_upload_dir() {
		$base = WP_CONTENT_DIR . '/uploads';
		return array(
			'basedir' => $base,
			'baseurl' => 'https://example.test/wp-content/uploads',
			'path'    => $base,
			'url'     => 'https://example.test/wp-content/uploads',
			'subdir'  => '',
			'error'   => false,
		);
	}
}

if ( ! function_exists( 'wp_mkdir_p' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $dir Dir.
	 * @return bool
	 */
	function wp_mkdir_p( $dir ) {
		return is_dir( (string) $dir ) || mkdir( (string) $dir, 0755, true );
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Shim.
	 *
	 * @param mixed $thing Thing.
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		return false;
	}
}

if ( ! function_exists( 'get_active_plugins' ) ) {
	/**
	 * Shim.
	 *
	 * @return string[]
	 */
	function wp_get_active_and_valid_plugins() {
		return array();
	}
}

if ( ! function_exists( 'did_action' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $tag Tag.
	 * @return int
	 */
	function did_action( $tag ) {
		return 0;
	}
}

if ( ! function_exists( 'has_filter' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $tag Tag.
	 * @return bool
	 */
	function has_filter( $tag ) {
		return false;
	}
}

if ( ! function_exists( 'plugin_basename' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $file File.
	 * @return string
	 */
	function plugin_basename( $file ) {
		return basename( dirname( (string) $file ) ) . '/' . basename( (string) $file );
	}
}

if ( ! function_exists( 'register_activation_hook' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $file File.
	 * @param mixed  $func Callback.
	 * @return void
	 */
	function register_activation_hook( $file, $func ) {
	}
}

if ( ! function_exists( 'register_deactivation_hook' ) ) {
	/**
	 * Shim.
	 *
	 * @param string $file File.
	 * @param mixed  $func Callback.
	 * @return void
	 */
	function register_deactivation_hook( $file, $func ) {
	}
}