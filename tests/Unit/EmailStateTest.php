<?php
/**
 * Unit tests for the email dedup state rules.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Unit;

use Farovation\WpDoctor\Email\EmailState;
use PHPUnit\Framework\TestCase;

/**
 * EmailState silence window + escalation rules against option shims.
 */
class EmailStateTest extends TestCase {

	/**
	 * Same fingerprint within the silence window is suppressed.
	 *
	 * @return void
	 */
	public function test_repeat_within_window_is_suppressed() {
		$GLOBALS['fwd_test_options'] = array();
		$state = new EmailState();

		$this->assertTrue( $state->allow_send( 'fp-1', 'high', 30 * 60 ) );
		$this->assertFalse( $state->allow_send( 'fp-1', 'high', 30 * 60 ) );
	}

	/**
	 * Severity escalation triggers a new email within the window.
	 *
	 * @return void
	 */
	public function test_severity_escalation_forces_send() {
		$GLOBALS['fwd_test_options'] = array();
		$state = new EmailState();

		$this->assertTrue( $state->allow_send( 'fp-2', 'high', 30 * 60 ) );
		$this->assertTrue( $state->allow_send( 'fp-2', 'critical', 30 * 60 ) );
	}

	/**
	 * Different fingerprints are always allowed.
	 *
	 * @return void
	 */
	public function test_distinct_fingerprints_allowed() {
		$GLOBALS['fwd_test_options'] = array();
		$state = new EmailState();

		$this->assertTrue( $state->allow_send( 'fp-a', 'high', 30 * 60 ) );
		$this->assertTrue( $state->allow_send( 'fp-b', 'high', 30 * 60 ) );
	}

	/**
	 * Backed by get_option/update_option shims.
	 *
	 * @return void
	 */
	public function test_options_used() {
		$GLOBALS['fwd_test_options'] = array();
		$state = new EmailState();
		$state->allow_send( 'fp-3', 'critical', 60 );

		$this->assertSame( 1, $state->today_count() );
	}
}