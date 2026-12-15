<?php
/**
 * Unit tests for Severity helpers.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Unit;

use Farovation\WpDoctor\Support\Severity;
use PHPUnit\Framework\TestCase;

/**
 * Severity ordering and validation.
 */
class SeverityTest extends TestCase {

	/**
	 * Weights are ordered worst-first.
	 *
	 * @return void
	 */
	public function test_ordering() {
		$this->assertGreaterThan( Severity::weight( Severity::HIGH ), Severity::weight( Severity::CRITICAL ) );
		$this->assertGreaterThan( Severity::weight( Severity::LOW ), Severity::weight( Severity::MEDIUM ) );
	}

	/**
	 * at_least compares properly.
	 *
	 * @return void
	 */
	public function test_at_least() {
			$this->assertTrue( Severity::at_least( Severity::CRITICAL, Severity::HIGH ) );
		$this->assertFalse( Severity::at_least( Severity::LOW, Severity::MEDIUM ) );
	}

	/**
	 * Invalid values never crash.
	 *
	 * @return void
	 */
	public function test_invalid() {
		$this->assertFalse( Severity::is_valid( 'mega-serious' ) );
		$this->assertSame( 1, Severity::weight( 'bogus' ) );
	}
}