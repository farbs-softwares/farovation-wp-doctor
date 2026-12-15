<?php
/**
 * Unit tests for PHP error log parsing.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Unit;

use Farovation\WpDoctor\Detection\ErrorsScanner;
use PHPUnit\Framework\TestCase;

/**
 * ErrorScanner parse behavior — the group classification is private, so we
 * test through reflection on the parser bits.
 */
class ErrorsScannerTest extends TestCase {

	/**
	 * Fatal errors map to type 'fatal'.
	 *
	 * @return void
	 */
	public function test_fatal_parsed() {
		$scanner = new ErrorsScanner();
		$parsed  = $this->parse( $scanner, '[16-Dec-2026 10:20:30 UTC] PHP Fatal error:  Call to undefined function foo() in /wp/wp-content/plugins/x/index.php on line 12' );

		$this->assertNotNull( $parsed );
		$this->assertSame( 'fatal', $parsed['type'] );
		$this->assertSame( '12', $parsed['line'] );
		$this->assertStringContainsString( 'undefined function foo', $parsed['message'] );
	}

	/**
	 * Warnings classify as warning groups.
	 *
	 * @return void
	 */
	public function test_warning_parsed() {
		$scanner = new ErrorsScanner();
		$parsed  = $this->parse( $scanner, '[16-Dec-2026 10:20:30 UTC] PHP Warning:  Undefined array key "x" in /wp/wp-content/plugins/y/file.php on line 5' );

		$this->assertNotNull( $parsed );
		$this->assertSame( 'warning', $parsed['type'] );
	}

	/**
	 * Lines that are not error lines return null.
	 *
	 * @return void
	 */
	public function test_non_error_ignored() {
		$scanner = new ErrorsScanner();
		$this->assertNull( $this->parse( $scanner, 'some unrelated line' ) );
	}

	/**
	 * Signature is stable for identical messages.
	 *
	 * @return void
	 */
	public function test_signature_stable() {
		$scanner = new ErrorsScanner();
		$a = $this->parse( $scanner, '[16-Dec-2026 10:20:30 UTC] PHP Warning:  foo in /wp/file.php on line 1' );
		$b = $this->parse( $scanner, '[16-Dec-2026 10:21:00 UTC] PHP Warning:  foo in /wp/file.php on line 1' );

		$this->assertSame( $a['signature'], $b['signature'] );
	}

	/**
	 * Invoke parse_error_line via reflection.
	 *
	 * @param ErrorsScanner $scanner Scanner.
	 * @param string        $line    Line.
	 * @return array<string,string>|null
	 */
	private function parse( ErrorsScanner $scanner, string $line ) {
		$ref = new \ReflectionMethod( $scanner, 'parse_error_line' );
		$ref->setAccessible( true );
		return $ref->invoke( $scanner, $line );
	}
}