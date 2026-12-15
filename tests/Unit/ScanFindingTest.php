<?php
/**
 * Unit tests for ScanFinding value.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Unit;

use Farovation\WpDoctor\Detection\ScanFinding;
use PHPUnit\Framework\TestCase;

/**
 * ScanFinding behavior.
 */
class ScanFindingTest extends TestCase {

	/**
	 * Value object exposes the constructor data.
	 *
	 * @return void
	 */
	public function test_fields_round_trip(): void {
		$finding = new ScanFinding(
			'health/debug_enabled',
			'medium',
			array( 'constant' => 'WP_DEBUG' ),
			'Debug on',
			'Summary text',
			array( 'WP_DEBUG' => true ),
			array( 'action' => 'fix', 'fix' => 'wp-config-fix-debug', 'risk' => 'low' )
		);

		$this->assertSame( 'health/debug_enabled', $finding->type() );
		$this->assertSame( 'medium', $finding->severity() );
		$this->assertSame( 'Debug on', $finding->title() );
		$this->assertArrayHasKey( 'WP_DEBUG', $finding->evidence() );
		$this->assertSame( 'low', $finding->recommendation()['risk'] );
		$this->assertSame( array( 'constant' => 'WP_DEBUG' ), $finding->fingerprint_parts() );
	}
}