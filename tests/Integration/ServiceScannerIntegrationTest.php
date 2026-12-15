<?php
/**
 * Integration test for Torob / partner service protection.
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
use Farovation\WpDoctor\Detection\ServiceScanner;
use Farovation\WpDoctor\Support\Settings;
use WP_UnitTestCase;

/**
 * Verifies the Torob path stays protected regardless of crawl findings.
 */
class ServiceScannerIntegrationTest extends FwdIntegrationTestCase {

	/**
	 * The known-services list always includes the Torob product route.
	 *
	 * @return void
	 */
	public function test_torob_path_always_listed() {
		$service = new ServiceScanner();
		$paths   = $service->protected_paths();

		$this->assertContains( '/wp-json/wcpe/v1/products', $paths );
		$this->assertContains( '/wp-json/torob-api/v1/', $paths );
	}

	/**
	 * Protected set includes emalls entry.
	 *
	 * @return void
	 */
	public function test_emalls_listed() {
		$service = new ServiceScanner();
		$known   = $service->known_services();

		$this->assertArrayHasKey( 'emalls', $known );
		$this->assertNotEmpty( $known['emalls']['paths'] );
	}

	/**
	 * A scan with no traffic still returns findings list (empty) without error.
	 *
	 * @return void
	 */
	public function test_scan_without_traffic_is_stable() {
		$service = new ServiceScanner();
		$context = new ScanContext(
			new Settings(),
			new EventRepository(),
			new MetricsRepository(),
			new ChangeRepository(),
			new JobRepository()
		);

		$findings = $service->run( $context );
		$this->assertIsArray( $findings );
	}
}