<?php
/**
 * Unit tests for Fingerprint generation.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Unit;

use Farovation\WpDoctor\Support\Fingerprint;
use PHPUnit\Framework\TestCase;

/**
 * Fingerprint determinism and stability.
 */
class FingerprintTest extends TestCase {

	/**
	 * Same type+parts produce the same fingerprint.
	 *
	 * @return void
	 */
	public function test_stable() {
		$a = Fingerprint::make( 'health/php_debug', array( 'constant' => 'WP_DEBUG' ) );
		$b = Fingerprint::make( 'health/php_debug', array( 'constant' => 'WP_DEBUG' ) );

		$this->assertSame( $a, $b );
		$this->assertSame( 64, strlen( $a ) );
	}

	/**
	 * Different parts produce different fingerprints.
	 *
	 * @return void
	 */
	public function test_distinct() {
		$a = Fingerprint::make( 'health/php_debug', array( 'constant' => 'WP_DEBUG' ) );
		$b = Fingerprint::make( 'health/php_debug', array( 'constant' => 'WP_DEBUG_DISPLAY' ) );

		$this->assertNotSame( $a, $b );
	}

	/**
	 * File hash is a sha256 of the contents.
	 *
	 * @return void
	 */
	public function test_file_hash() {
		$file = tempnam( sys_get_temp_dir(), 'fwd-test' );
		file_put_contents( $file, 'hello world' );

		$this->assertSame( hash( 'sha256', 'hello world' ), Fingerprint::file_hash( $file ) );
		$this->assertSame( '', Fingerprint::file_hash( $file . '.missing' ) );

		unlink( $file );
	}
}