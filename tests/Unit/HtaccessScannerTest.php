<?php
/**
 * Unit tests for the .htaccess scanner.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Unit;

use Farovation\WpDoctor\Detection\HtaccessScanner;
use PHPUnit\Framework\TestCase;

/**
 * .htaccess rule analysis.
 */
class HtaccessScannerTest extends TestCase {

	/**
	 * A duplicate RewriteEngine is flagged.
	 *
	 * @return void
	 */
	public function test_duplicate_rewrite_engine() {
		$scanner = new HtaccessScanner();
		$result  = $this->invoke( $scanner, 'check_duplicates', "RewriteEngine On\nRewriteEngine On\n# BEGIN WordPress\n", '.htaccess' );

		$types = array_map( static function ( $f ) {
			return $f->type();
		}, $result );

		$this->assertContains( 'htaccess/duplicate_rewriteengine', $types );
	}

	/**
	 * A googlebot block is flagged as high.
	 *
	 * @return void
	 */
	public function test_blocked_bots() {
		$scanner = new HtaccessScanner();
		$result  = $this->invoke( $scanner, 'check_blocked_bots', "RewriteCond %{HTTP_USER_AGENT} Googlebot\nDeny from all", '.htaccess' );

		$this->assertNotEmpty( $result );
		$this->assertSame( 'high', $result[0]->severity() );
	}

	/**
	 * Blocking the whole wp-json namespace is flagged.
	 *
	 * @return void
	 */
	public function test_wpjson_blocked() {
		$scanner = new HtaccessScanner();
		$result  = $this->invoke( $scanner, 'check_blocked_api', "RewriteRule ^wp-json - [F]", '.htaccess' );

		$types = array_map( static function ( $f ) {
			return $f->type();
		}, $result );

		$this->assertContains( 'htaccess/wpjson_blocked', $types );
		$this->assertSame( 'high', $result[0]->severity() );
	}

	/**
	 * Torob API path forced 403 is flagged high.
	 *
	 * @return void
	 */
	public function test_torob_api_blocked() {
		$scanner = new HtaccessScanner();
		$result  = $this->invoke( $scanner, 'check_blocked_api', 'RewriteRule ^wp-json/wcpe/v1/products - [F]', '.htaccess' );

		$types = array_map( static function ( $f ) {
			return $f->type();
		}, $result );

		$this->assertContains( 'htaccess/torob_api_blocked', $types );
		$this->assertSame( 'high', $result[0]->severity() );
	}

	/**
	 * Invoke private checker for brevity.
	 *
	 * @param HtaccessScanner $scanner Scanner.
	 * @param string          $method  Method.
	 * @param mixed           ...$args Args.
	 * @return array
	 */
	private function invoke( HtaccessScanner $scanner, string $method, ...$args ): array {
		$ref = new \ReflectionMethod( $scanner, $method );
		$ref->setAccessible( true );
		return (array) $ref->invokeArgs( $scanner, $args );
	}
}