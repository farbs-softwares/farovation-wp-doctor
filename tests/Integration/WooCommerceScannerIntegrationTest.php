<?php
/**
 * Integration test for the WooCommerce scanner behavior when WooCommerce is
 * present or absent.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Integration;

use Farovation\WpDoctor\Contracts\ChangeRepository as ChangeRepositoryContract;
use Farovation\WpDoctor\Contracts\JobRepository as JobRepositoryContract;
use Farovation\WpDoctor\Database\ChangeRepository;
use Farovation\WpDoctor\Database\EventRepository;
use Farovation\WpDoctor\Database\JobRepository;
use Farovation\WpDoctor\Database\MetricsRepository;
use Farovation\WpDoctor\Detection\ScanContext;
use Farovation\WpDoctor\Detection\WooCommerceScanner;
use Farovation\WpDoctor\Support\Settings;
use WP_UnitTestCase;

/**
 * WooCommerce absence / presence handling.
 */
class WooCommerceScannerIntegrationTest extends FwdIntegrationTestCase {

	/**
	 * When WooCommerce is missing the scanner returns no findings.
	 *
	 * @return void
	 */
	public function test_returns_empty_without_woocommerce() {
		if ( class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce active in this environment.' );
		}

		$scanner = new WooCommerceScanner();
		$context = $this->context();

		$this->assertSame( array(), $scanner->run( $context ) );
	}

	/**
	 * Scanner key is stable.
	 *
	 * @return void
	 */
	public function test_key() {
		$this->assertSame( 'woocommerce', ( new WooCommerceScanner() )->key() );
	}

	/**
	 * Build a ScanContext backed by real repositories.
	 *
	 * @return ScanContext
	 */
	private function context(): ScanContext {
		return new ScanContext(
			new Settings(),
			new EventRepository(),
			new MetricsRepository(),
			new ChangeRepository(),
			new JobRepository()
		);
	}
}