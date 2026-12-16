<?php
/**
 * Central site repository.
 *
 * @package Farovation_WpDoctor_Central
 */

namespace Farovation\WpDoctor\Central\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Data access for registered sites.
 */
final class SiteRepository {

	/**
	 * Register or update a site by its site_id.
	 *
	 * @param string $site_id Site id.
	 * @param string $site_url Site URL.
	 * @param string $label Label.
	 * @param string $api_key API key.
	 * @return int Site id.
	 */
	public function upsert( string $site_id, string $site_url, string $label = '', string $api_key = '' ): int {
		global $wpdb;
		$table = ( new Schema() )->sites_table();
		$now   = current_time( 'mysql', true );

		$existing = $this->find_by_site_id( $site_id );
		if ( $existing ) {
			$wpdb->update(
				$table,
				array(
					'site_url'    => esc_url_raw( $site_url ),
					'label'       => sanitize_text_field( $label ),
					'updated_at'  => $now,
					'api_key'     => '' !== $api_key ? $api_key : (string) $existing->api_key,
				),
				array( 'site_id' => $site_id )
			);
			return (int) $existing->id;
		}

		$wpdb->insert(
			$table,
			array(
				'site_id'    => sanitize_key( $site_id ),
				'site_url'   => esc_url_raw( $site_url ),
				'label'      => sanitize_text_field( $label ),
				'api_key'    => sanitize_key( $api_key ),
				'active'     => 1,
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Find by site_id.
	 *
	 * @param string $site_id Site id.
	 * @return object|null
	 */
	public function find_by_site_id( string $site_id ) {
		global $wpdb;
		$table = ( new Schema() )->sites_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE site_id = %s LIMIT 1", $site_id ) );
		return $row ? $row : null;
	}

	/**
	 * Find by id.
	 *
	 * @param int $id Row id.
	 * @return object|null
	 */
	public function find( int $id ) {
		global $wpdb;
		$table = ( new Schema() )->sites_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ) );
		return $row ? $row : null;
	}

	/**
	 * Update last-seen + payload.
	 *
	 * @param string $site_id Site id.
	 * @param int    $health  Health score.
	 * @param string $payload JSON payload.
	 * @return void
	 */
	public function touch( string $site_id, int $health, string $payload ): void {
		global $wpdb;
		$table = ( new Schema() )->sites_table();
		$wpdb->update(
			$table,
			array(
				'last_seen_at'  => current_time( 'mysql', true ),
				'last_health'   => max( 0, min( 100, $health ) ),
				'last_payload'  => $payload,
				'updated_at'    => current_time( 'mysql', true ),
			),
			array( 'site_id' => $site_id )
		);
	}

	/**
	 * List sites (optionally only active).
	 *
	 * @param bool $active_only Only active.
	 * @return object[]
	 */
	public function all( bool $active_only = false ): array {
		global $wpdb;
		$table = ( new Schema() )->sites_table();
		$sql   = "SELECT * FROM {$table}";
		if ( $active_only ) {
			$sql .= ' WHERE active = 1';
		}
		$sql .= ' ORDER BY last_seen_at DESC, label ASC';
		$rows = $wpdb->get_results( $sql );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Toggle active.
	 *
	 * @param int  $id     Site id.
	 * @param bool $active Active.
	 * @return void
	 */
	public function set_active( int $id, bool $active ): void {
		global $wpdb;
		$wpdb->update(
			( new Schema() )->sites_table(),
			array( 'active' => $active ? 1 : 0 ),
			array( 'id' => $id )
		);
	}

	/**
	 * Regenerate api key.
	 *
	 * @param int $id Site id.
	 * @return string New key.
	 */
	public function rotate_key( int $id ): string {
		global $wpdb;
		$key = bin2hex( random_bytes( 32 ) );
		$wpdb->update(
			( new Schema() )->sites_table(),
			array( 'api_key' => $key ),
			array( 'id' => $id )
		);
		return $key;
	}
}