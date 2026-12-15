<?php
/**
 * Integration test against a real WooCommerce installation.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Integration;

use Farovation\WpDoctor\Database\ChangeRepository;
use Farovation\WpDoctor\Database\EventRepository;
use Farovation\WpDoctor\Database\JobRepository;
use Farovation\WpDoctor\Database\MetricsRepository;
use Farovation\WpDoctor\Detection\ScanContext;
use Farovation\WpDoctor\Detection\WooCommerceScanner;
use Farovation\WpDoctor\Support\Compat;
use Farovation\WpDoctor\Support\Settings;

/**
 * Run with tests/bootstrap-woocommerce.php (WooCommerce active).
 */
class WooCommerceLiveScannerTest extends FwdIntegrationTestCase {

	/**
	 * When WooCommerce is active the scanner runs without throwing.
	 *
	 * @return void
	 */
	public function test_scanner_runs_when_woocommerce_active() {
		if ( ! Compat::is_woocommerce_active() ) {
			$this->markTestSkipped( 'Requires active WooCommerce (use bootstrap-woocommerce.php).' );
		}

		$scanner = new WooCommerceScanner();
		$context = new ScanContext(
			new Settings(),
			new EventRepository(),
			new MetricsRepository(),
			new ChangeRepository(),
			new JobRepository(),
			true
		);

		$findings = $scanner->run( $context );

		$this->assertIsArray( $findings );
		foreach ( $findings as $finding ) {
			$this->assertInstanceOf( \Farovation\WpDoctor\Detection\ScanFinding::class, $finding );
		}
	}

	/**
	 * The WooCommerce version scan uses WC_VERSION when defined.
	 *
	 * @return void
	 */
	public function test_wc_version_constant_present() {
		if ( ! Compat::is_woocommerce_active() ) {
			$this->markTestSkipped( 'Requires active WooCommerce.' );
		}
		$this->assertNotEmpty( defined( 'WC_VERSION' ) ? WC_VERSION : '' );
	}
}