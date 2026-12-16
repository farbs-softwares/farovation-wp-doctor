<?php
/**
 * Lightweight PSR-4 autoloader for the central plugin.
 *
 * @package Farovation_WpDoctor_Central
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'Farovation\\WpDoctor\\Central\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$file     = FWD_CENTRAL_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	},
	true,
	true
);