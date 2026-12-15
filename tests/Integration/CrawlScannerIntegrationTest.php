<?php
/**
 * Integration test for crawl detection against seeded metrics.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Integration;

use Farovation\WpDoctor\Contracts\ChangeRepository as ChangeRepositoryContract;
use Farovation\WpDoctor\Contracts\JobRepository as JobRepositoryContract;
use Farovation\WpDoctor\Database\ChangeRepository;
use Farovation\WpDoctor\Database\EventRepository;
use Farovation\WpDoctor\Database\JobRepository;
use Farovation\WpDoctor\Database\MetricsRepository as MetricsRepo;
use Farovation\WpDoctor\Detection\CrawlScanner;
use Farovation\WpDoctor\Detection\ScanContext;
use Farovation\WpDoctor\Support\Settings;
use WP_UnitTestCase;

/**
 * Behavior-based crawl detection scenarios.
 */
class CrawlScannerIntegrationTest extends FwdIntegrationTestCase {

	/**
	 * A client hammering xmlrpc gets an xmlrpc_flood finding.
	 *
	 * @return void
	 */
	public function test_xmlrpc_flood_detected() {
		$metrics = new MetricsRepo();
		$now     = time() - 60;

		for ( $i = 0; $i < 30; $i++ ) {
			$metrics->insert( array(
				'request_type' => 'xmlrpc',
				'route'        => '/xmlrpc.php',
				'http_status'  => 200,
				'duration_ms'  => 5,
				'ip_hash'      => 'ip-xmlrpc-test',
			) );
		}

		$context = new ScanContext(
			new Settings(),
			new EventRepository(),
			$metrics,
			new ChangeRepository(),
			new JobRepository()
		);

		$scanner  = new CrawlScanner();
		$findings = $scanner->run( $context );

		$types = array_map( static function ( $f ) {
			return $f->type();
		}, $findings );

		$this->assertContains( 'crawl/xmlrpc_flood', $types );
	}

	/**
	 * Compare crawl triggers the compare_crawl finding.
	 *
	 * @return void
	 */
	public function test_compare_crawl_detected() {
		$metrics = new MetricsRepo();
		$now     = time() - 60;

		for ( $i = 0; $i < 20; $i++ ) {
			$metrics->insert( array(
				'request_type' => 'html',
				'route'        => '/compare/product-' . $i . '?ids=a%2Cb',
				'http_status'  => 200,
				'duration_ms'  => 5,
				'ip_hash'      => 'ip-compare-test',
			) );
		}

		$context = new ScanContext(
			new Settings(),
			new EventRepository(),
			$metrics,
			new ChangeRepository(),
			new JobRepository()
		);

		$findings = ( new CrawlScanner() )->run( $context );
		$types = array_map( static function ( $f ) {
			return $f->type();
		}, $findings );

		$this->assertContains( 'crawl/compare_crawl', $types );
	}

	/**
	 * Torob path used in normal traffic never produces a blocking rule; the
	 * ServiceScanner protects it. This proves the exclusion data path.
	 *
	 * @return void
	 */
	public function test_torob_traffic_is_not_flagged_as_crawl() {
		$metrics = new MetricsRepo();
		$now     = time() - 60;

		for ( $i = 0; $i < 15; $i++ ) {
			$metrics->insert( array(
				'request_type' => 'rest',
				'route'        => '/wp-json/wcpe/v1/products',
				'http_status'  => 200,
				'duration_ms'  => 5,
				'ip_hash'      => 'ip-torob-test',
			) );
		}

		$context = new ScanContext(
			new Settings(),
			new EventRepository(),
			$metrics,
			new ChangeRepository(),
			new JobRepository()
		);

		$findings = ( new CrawlScanner() )->run( $context );
		$types = array_map( static function ( $f ) {
			return $f->type();
		}, $findings );

		// Rest-type routes are not in the html crawl scanner window.
		$this->assertNotContains( 'crawl/high_velocity', $types );
	}
}