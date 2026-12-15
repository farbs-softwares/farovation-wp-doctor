<?php
/**
 * Severity levels for events and alerts.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Support;

/**
 * Severity constants.
 */
final class Severity {

	const CRITICAL = 'critical';
	const HIGH     = 'high';
	const MEDIUM   = 'medium';
	const LOW      = 'low';
	const INFO     = 'info';

	/**
	 * All severities ordered from most to least severe.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array( self::CRITICAL, self::HIGH, self::MEDIUM, self::LOW, self::INFO );
	}

	/**
	 * Whether the given value is a valid severity.
	 *
	 * @param string $severity Severity value.
	 * @return bool
	 */
	public static function is_valid( string $severity ): bool {
		return in_array( $severity, self::all(), true );
	}

	/**
	 * Numeric weight used for ordering comparisons. Lower is worse.
	 *
	 * @param string $severity Severity value.
	 * @return int
	 */
	public static function weight( string $severity ): int {
		$weights = array(
			self::CRITICAL => 5,
			self::HIGH     => 4,
			self::MEDIUM   => 3,
			self::LOW      => 2,
			self::INFO     => 1,
		);
		return $weights[ $severity ] ?? 1;
	}

	/**
	 * Whether severity A is more (or equally) severe than severity B.
	 *
	 * @param string $a Severity A.
	 * @param string $b Severity B.
	 * @return bool
	 */
	public static function at_least( string $a, string $b ): bool {
		return self::weight( $a ) >= self::weight( $b );
	}
}
