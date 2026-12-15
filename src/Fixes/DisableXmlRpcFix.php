<?php
/**
 * Disable XML-RPC with dependency check.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Fixes;

defined( 'ABSPATH' ) || exit;

/**
 * Disables XML-RPC via filter unless a dependency (Jetpack, Akismet,
 * payment callbacks, known plugins) is present. Medium risk by design; the
 * dependency gate is always evaluated.
 */
final class DisableXmlRpcFix implements Fix {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'disable-xmlrpc';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'Disable XML-RPC', 'farovation-wp-doctor' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Blocks XML-RPC requests via a mu-style filter once plugin dependencies are verified absent.', 'farovation-wp-doctor' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk(): string {
		return 'medium';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_low_risk(): bool {
		return false;
	}

	/**
	 * Plugins that depend on XML-RPC.
	 *
	 * @return string[]
	 */
	private function dependencies(): array {
		$defaults = array(
			'jetpack',
			'akismet',
			'woo-paypal',
			'woocommerce-gateway-paypal-express-checkout',
			'wpml',
			'sitepress',
			'yoast',
		);
		return apply_filters( 'fwd_xmlrpc_dependencies', $defaults );
	}

	/**
	 * Find installed dependencies.
	 *
	 * @return string[]
	 */
	private function active_dependencies(): array {
		$plugins = function_exists( 'get_option' ) ? (array) get_option( 'active_plugins', array() ) : array();

		$deps = $this->dependencies();
		$found = array();
		foreach ( $plugins as $plugin ) {
			$slug = strtok( (string) $plugin, '/' ) ?: (string) $plugin;
			foreach ( $deps as $dep ) {
				if ( false !== strpos( $slug, $dep ) ) {
					$found[] = $slug;
				}
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function dry_run( FixRequest $request ): FixResult {
		$deps = $this->active_dependencies();
		if ( ! empty( $deps ) ) {
			return FixResult::skipped( sprintf(
				/* translators: %s: list of plugins. */
				__( 'XML-RPC must stay enabled: %s depends on it.', 'farovation-wp-doctor' ),
				implode( ', ', $deps )
			) );
		}

		$current = (bool) apply_filters( 'xmlrpc_enabled', true );
		if ( ! $current ) {
			return FixResult::skipped( __( 'XML-RPC is already disabled.', 'farovation-wp-doctor' ) );
		}

		return FixResult::dry( __( 'No dependency found; XML-RPC would be disabled via filter.', 'farovation-wp-doctor' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply( FixRequest $request ): FixResult {
		$deps = $this->active_dependencies();
		if ( ! empty( $deps ) ) {
			return FixResult::skipped( sprintf(
				/* translators: %s: list of plugins. */
				__( 'Blocked by dependency check: %s.', 'farovation-wp-doctor' ),
				implode( ', ', $deps )
			) );
		}

		// Persist the disable flag; the Plugin class hooks it.
		$applied = update_option( 'fwd_disable_xmlrpc', 1, false );

		if ( ! $applied ) {
			return FixResult::failed( __( 'Could not persist the XML-RPC disable flag.', 'farovation-wp-doctor' ) );
		}

		return FixResult::ok( __( 'XML-RPC disabled. Requests to /xmlrpc.php now return 403.', 'farovation-wp-doctor' ) )->details_with_backup( '', 1 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function rollback( FixRequest $request ): FixResult {
		delete_option( 'fwd_disable_xmlrpc' );
		return FixResult::ok( __( 'XML-RPC re-enabled.', 'farovation-wp-doctor' ) );
	}
}
