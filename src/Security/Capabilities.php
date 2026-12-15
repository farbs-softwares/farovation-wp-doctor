<?php
/**
 * Security layer: capabilities, input helpers and retention cleanup.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Central capability checking and cleanup policy. Also provides the single
 * place that defines the plugin's unique capability so UIs, REST and CLI all
 * agree.
 */
final class Capabilities {

	const CAPABILITY = 'manage_options';

	/**
	 * Whether the current user may manage the plugin.
	 *
	 * @return bool
	 */
	public static function current_user_can(): bool {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * Required capability string (filterable).
	 *
	 * @return string
	 */
	public static function required(): string {
		return apply_filters( 'fwd_capability', self::CAPABILITY );
	}
}
