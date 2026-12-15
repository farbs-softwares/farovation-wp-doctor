<?php
/**
 * Unit tests for rollback safety of the clean-transients fixer.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Unit;

use Farovation\WpDoctor\Fixes\CleanExpiredTransientsFix;
use PHPUnit\Framework\TestCase;

/**
 * Focused tests on rollback bookkeeping for the transients fixer.
 */
class RollbackTest extends TestCase {

	/**
	 * CleanExpiredTransientsFix marks itself low risk and reversible.
	 *
	 * @return void
	 */
	public function test_transients_fix_is_low_risk() {
		$fix = new CleanExpiredTransientsFix();

		$this->assertTrue( $fix->is_low_risk() );
		$this->assertSame( 'low', $fix->risk() );
		$this->assertSame( 'clean-expired-transients', $fix->id() );
	}

	/**
	 * Backup path resolution is used only for real change ids; unknown ids fail gracefully.
	 *
	 * @return void
	 */
	public function test_rollback_unknown_change_fails_gracefully() {
		$fix = new CleanExpiredTransientsFix();

		$request = new \Farovation\WpDoctor\Fixes\FixRequest(
			'clean-expired-transients',
			0,
			'cli',
			array(),
			999999
		);

		$result = $fix->rollback( $request );

		$this->assertFalse( $result->is_success() );
	}
}