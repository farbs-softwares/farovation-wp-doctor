<?php
/**
 * Partner services detection: Torob, Emalls and configurable lookalikes.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

use Farovation\WpDoctor\Support\Hashing;

defined( 'ABSPATH' ) || exit;

/**
 * Identifies legitimate affiliate/extractor services (Torob, Emalls, …) from
 * request metrics. Every identified route is registered in the event stream
 * AND stored in options so the security/firewall layers always exclude it
 * from blocking. The signature list is data-driven and filterable.
 */
final class ServiceScanner implements Scanner {

	/**
	 * Known services and their identifiers, filterable via
	 * 'fwd_known_services'. Each entry: name, paths, plugin, external hosts,
	 * user_agent.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function known_services(): array {
		$defaults = array(
			'torob' => array(
				'label'         => __( 'Torob (affiliate product aggregator)', 'farovation-wp-doctor' ),
				'paths'         => array( '/wp-json/wcpe/v1/products', '/wp-json/torob-api/v1/' ),
				'plugins'       => array( 'products-extractor-for-woocommerce' ),
				'external_hosts' => array( 'extractor.torob.com', 'api.torob.com' ),
				'user_agents'   => array(),
			),
			'emalls' => array(
				'label'         => __( 'Emalls (price comparison)', 'farovation-wp-doctor' ),
				'paths'         => array( '/wp-json/emalls/v1', '/wp-json/emalls-api/v1' ),
				'plugins'       => array(),
				'external_hosts' => array( 'api.emalls.ir', 'emalls.ir' ),
				'user_agents'   => array( 'Emalls', 'emalls', 'EmallsBot', 'EmallsSpider' ),
			),
		);

		/**
		 * Filter the service definitions used to protect partner routes.
		 *
		 * @param array<string,array<string,mixed>> $defaults Default services.
		 */
		return apply_filters( 'fwd_known_services', $defaults );
	}

	/**
	 * Aggregate the exact protected path patterns (used by the firewall).
	 *
	 * @return string[]
	 */
	public function protected_paths(): array {
		$paths = array();
		foreach ( $this->known_services() as $service ) {
			foreach ( (array) ( $service['paths'] ?? array() ) as $path ) {
				$paths[] = (string) $path;
			}
		}
		return $paths;
	}

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'service';
	}

	/**
	 * {@inheritDoc}
	 */
	public function run( ScanContext $context ): array {
		$services = $this->known_services();
		$routes   = empty( $context->settings()->get( 'bot_exclude_paths', array() ) )
			? array()
			: (array) $context->settings()->get( 'bot_exclude_paths', array() );

		$routes = array_merge( $routes, $this->protected_paths() );

		// Detect enabled plugin presence matches.
		$active_plugins = function_exists( 'get_option' ) ? (array) get_option( 'active_plugins', array() ) : array();

		$findings = array();

		// Inspect recent metrics for these paths.
		$since   = time() - DAY_IN_SECONDS;
		$expensive = $context->metrics()->expensive_routes( $since );

		$route_found = array();
		foreach ( $expensive as $row ) {
			foreach ( $services as $key => $service ) {
				foreach ( (array) $service['paths'] as $path ) {
					if ( 0 === strpos( (string) $row->route, $path ) ) {
						$route_found[ $key ]['paths'][ $path ] = array(
							'routes'       => (int) $row->sample_count,
							'avg_ms'       => (int) $row->avg_duration_ms,
						);
					}
				}
			}
		}

		// Plugin detection.
		foreach ( $services as $key => $service ) {
			foreach ( (array) $service['plugins'] as $plugin ) {
				foreach ( $active_plugins as $active ) {
					if ( false !== strpos( (string) $active, $plugin ) ) {
						$route_found[ $key ]['plugin'][] = $plugin;
					}
				}
			}
		}

		foreach ( $route_found as $key => $data ) {
			$service = $services[ $key ];

			$evidence = array(
				'name'  => $service['label'],
				'paths' => array_keys( (array) ( $data['paths'] ?? array() ) ),
				'plugin' => $data['plugin'] ?? array(),
			);

			$has_requests = ! empty( $data['paths'] );
			$has_plugin   = ! empty( $data['plugin'] );

			if ( ! $has_requests && ! $has_plugin ) {
				continue;
			}

			$state = 'active';
			if ( $has_plugin && ! $has_requests ) {
				$state = 'plugin-installed-no-traffic';
			}

			$findings[] = new ScanFinding(
				'service/' . $key,
				'info',
				array( 'service' => $key, 'state' => $state ),
				sprintf(
					/* translators: %s: service name. */
					__( '%s detected — kept unblocked', 'farovation-wp-doctor' ),
					$service['label']
				),
				sprintf(
					/* translators: 1: service name, 2: state description. */
					__( '%1$s is identified on this site and its routes are excluded from bot blocking (%2$s).', 'farovation-wp-doctor' ),
					$service['label'],
					$this->state_label( $state )
				),
				$evidence,
				array(
					'action'      => 'none',
					'risk'        => 'none',
					'protected'   => true,
					'note'        => __( 'These routes are protected and must never be blocked, even by bot rules.', 'farovation-wp-doctor' ),
				)
			);
		}

		// Persist protected paths in a dedicated option the firewall reads.
		$detected_protected = $this->detected_protected_paths( $route_found, $services );
		if ( ! empty( $detected_protected ) ) {
			update_option( 'fwd_protected_paths', array_values( array_unique( $detected_protected ) ), false );
		}

		return $findings;
	}

	/**
	 * The set of exact protected paths for detected services.
	 *
	 * @param array<string,array<string,mixed>> $route_found Detected service data.
	 * @param array<string,array<string,mixed>> $services    Service definitions.
	 * @return string[]
	 */
	private function detected_protected_paths( array $route_found, array $services ): array {
		$paths = array();
		foreach ( $route_found as $key => $data ) {
			if ( empty( $services[ $key ]['paths'] ) ) {
				continue;
			}
			foreach ( (array) $services[ $key ]['paths'] as $path ) {
				$paths[] = (string) $path;
			}
		}
		return $paths;
	}

	/**
	 * Human label for state.
	 *
	 * @param string $state State key.
	 * @return string
	 */
	private function state_label( string $state ): string {
		$labels = array(
			'active'                  => __( 'active with live request traffic', 'farovation-wp-doctor' ),
			'plugin-installed-no-traffic' => __( 'extraction plugin installed, no recent traffic', 'farovation-wp-doctor' ),
		);
		return $labels[ $state ] ?? $state;
	}
}
