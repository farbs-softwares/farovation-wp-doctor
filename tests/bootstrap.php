<?php
/**
 * Test bootstrap: loads the plugin in a WP context or a bare environment.
 *
 * @package Farovation_WpDoctor
 */

// If WP_PHPUNIT tests are present, use them.
if ( file_exists( $wp_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: '' ) ) {
	require_once $wp_tests_dir . '/includes/functions.php';

	// Optional: load WooCommerce before the plugin (set FWD_TEST_WOOCOMMERCE=1).
	$wc_path = getenv( 'FWD_TEST_WOOCOMMERCE_PLUGIN' );
	if ( $wc_path ) {
		\tests_add_filter(
			'muplugins_loaded',
			static function () use ( $wc_path ) {
				if ( file_exists( $wc_path ) ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride, WordPressVIPMinimum.Files.IncludingFile
					require_once $wc_path;
				}
			},
			1
		);
	}

	// Load the plugin (without firing its hooks during install).
	\tests_add_filter(
		'muplugins_loaded',
		static function () {
			require_once dirname( __DIR__ ) . '/farovation-wp-doctor.php';
		}
	);

	// Register the PHPUnit Polyfills autoload for the WP test suite.
	$polyfills = dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
	if ( file_exists( $polyfills ) && ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
		define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills/' );
	} else {
		require_once $polyfills;
	}

		// Preload the integration base class after WP classes exist.
		require_once $wp_tests_dir . '/includes/bootstrap.php';

		if ( file_exists( dirname( __DIR__ ) . '/tests/Integration/FwdIntegrationTestCase.php' ) ) {
			require_once dirname( __DIR__ ) . '/tests/Integration/FwdIntegrationTestCase.php';
		}
} else {
	// Bare fallback for unit tests: define minimal WP shims.
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', dirname( __DIR__ ) . '/' );
		define( 'WP_CONTENT_DIR', dirname( __DIR__ ) . '/wp-content' );
	}
	if ( ! function_exists( 'add_action' ) ) {
		require_once dirname( __DIR__ ) . '/tests/Fixtures/wp-shims.php';
	}
	require_once dirname( __DIR__ ) . '/farovation-wp-doctor.php';
}