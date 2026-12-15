<?php
/**
 * Shared integration test base: ensures plugin tables exist.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Integration;

use Farovation\WpDoctor\Database\Schema;
use WP_UnitTestCase;

/**
 * Base for integration tests that touch plugin tables.
 */
abstract class FwdIntegrationTestCase extends WP_UnitTestCase {

	/**
	 * Install the plugin schema before each test class run.
	 *
	 * @return void
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		( new Schema() )->install();
	}
}