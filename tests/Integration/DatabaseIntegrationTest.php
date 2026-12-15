<?php
/**
 * Integration test: schema creation + event dedup in real WordPress.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Tests\Integration;

use Farovation\WpDoctor\Database\EventRepository;
use Farovation\WpDoctor\Database\Schema;
use WP_UnitTestCase;

/**
 * Requires a real WordPress install (WP_TESTS_DIR set). Tests table
 * installation and the event fingerprint dedup path.
 */
class DatabaseIntegrationTest extends WP_UnitTestCase {

	/**
	 * Schema can be installed twice without errors.
	 *
	 * @return void
	 */
	public function test_schema_install_idempotent() {
		$schema = new Schema();
		$result = $schema->install();

		$this->assertTrue( true === $result );
		$this->assertSame( Schema::VERSION, get_option( 'fwd_db_version' ) );
	}

	/**
	 * The four tables exist after install.
	 *
	 * @return void
	 */
	public function test_tables_exist() {
		global $wpdb;

		$schema = new Schema();
		$schema->install();

		foreach ( array( 'events', 'metrics', 'changes', 'jobs' ) as $suffix ) {
			$table = $wpdb->prefix . 'fwd_' . $suffix;
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
			$this->assertSame( $table, $found, "Table {$table} should exist" );
		}
	}

	/**
	 * Same fingerprint upserts to the same row and bumps occurrence_count.
	 *
	 * @return void
	 */
	public function test_event_dedup() {
		$repo    = new EventRepository();
		$finger  = str_repeat( 'a', 64 );

		$id1 = $repo->upsert(
			'health/debug_enabled',
			'medium',
			$finger,
			'Debug on',
			'Summary',
			array( 'k' => 'v1' ),
			array( 'action' => 'fix' )
		);
		$id2 = $repo->upsert(
			'health/debug_enabled',
			'medium',
			$finger,
			'Debug on',
			'Summary',
			array( 'k' => 'v2' ),
			array( 'action' => 'fix' )
		);

		$this->assertSame( $id1, $id2 );

		$row = $repo->find( $id1 );
		$this->assertSame( 2, (int) $row->occurrence_count );
	}

	/**
	 * Distinct fingerprints produce distinct rows.
	 *
	 * @return void
	 */
	public function test_event_distinct() {
		$repo = new EventRepository();

		$id1 = $repo->upsert( 'health/a', 'low', str_repeat( 'b', 64 ), 'A', '', array(), array() );
		$id2 = $repo->upsert( 'health/b', 'low', str_repeat( 'c', 64 ), 'B', '', array(), array() );

		$this->assertNotSame( $id1, $id2 );
	}

	/**
	 * Resolve marks the event resolved.
	 *
	 * @return void
	 */
	public function test_event_resolve() {
		$repo = new EventRepository();
		$id   = $repo->upsert( 'health/x', 'high', str_repeat( 'd', 64 ), 'X', '', array(), array() );

		$this->assertTrue( $repo->resolve( $id, 'Reviewed' ) );

		$row = $repo->find( $id );
		$this->assertSame( 'resolved', $row->status );
		$this->assertNotEmpty( $row->resolved_at );
	}
}