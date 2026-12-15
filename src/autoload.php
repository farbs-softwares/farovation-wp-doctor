<?php
/**
 * Lightweight PSR-4 autoloader for the Farovation\WpDoctor namespace.
 * Works without a Composer-generated autoloader in production.
 *
 * @package Farovation_WpDoctor
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'Farovation\\WpDoctor\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$file     = FAROVATION_WP_DOCTOR_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	},
	true,
	true
);
