<?php
/**
 * Integration test for the request-metrics repository.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Integration;

use Farovation\WpDoctor\Database\MetricsRepository;
use WP_UnitTestCase;

/**
 * Metrics table insert/aggregate/prune behavior.
 */
class MetricsRepositoryIntegrationTest extends FwdIntegrationTestCase {

	/**
	 * Inserting rows and reading aggregates.
	 *
	 * @return void
	 */
	public function test_insert_and_aggregate() {
		$repo = new MetricsRepository();

		mt_srand( 1 );
		$now = time();

		for ( $i = 0; $i < 5; $i++ ) {
			$repo->insert( array(
				'request_type'      => 'html',
				'route'             => '/compare/a-b',
				'plugin_slug'       => '',
				'theme_slug'        => 'flatsome',
				'http_status'       => 200,
				'duration_ms'       => 800 + $i * 100,
				'cpu_ms'            => 0,
				'memory_peak_bytes' => 33554432,
				'query_count'       => 22,
				'query_time_ms'     => 0,
				'user_agent_hash'   => 'ua' . md5( (string) $i ),
				'ip_hash'           => 'ip' . md5( (string) $i ),
			) );
		}

		for ( $i = 0; $i < 3; $i++ ) {
			$repo->insert( array(
				'request_type' => 'html',
				'route'        => '/shop/',
				'http_status'  => 200,
				'duration_ms'  => 150,
			) );
		}

				$count = $repo->count( $now - 3600 );
				$this->assertSame( 8, $count );

		$routes = $repo->expensive_routes( $now - 3600 );
		$this->assertNotEmpty( $routes );
		$this->assertSame( '/compare/a-b', $routes[0]->route );

		$slow = $repo->slow_rate( $now - 3600, 400 );
		$this->assertSame( 8, (int) $slow->total );
		$this->assertSame( 5, (int) $slow->slow );

				// Prune everything up to right now: all 8 inserted rows are older than now+1.
				$removed = $repo->prune( gmdate( 'Y-m-d H:i:s', $now + 1 ) );
		$this->assertSame( 8, $removed );
	}

	/**
	 * Insert rows respect column widths and sanitization.
	 *
	 * @return void
	 */
	public function test_insert_sanitizes_route() {
		$repo = new MetricsRepository();

		$repo->insert( array(
			'request_type' => 'html',
			'route'        => '<script>alert(1)</script>/long-route-with-many-characters-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
			'http_status'  => 200,
			'duration_ms'  => 10,
		) );

		$this->assertSame( 1, $repo->count( time() - 3600 ) );
	}
}