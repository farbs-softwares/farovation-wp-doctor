<?php
/**
 * Scanner interface.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Contract every scan category implements. Scanners return findings without
 * performing side effects (no writes, no emails).
 */
interface Scanner {

	/**
	 * Unique scanner key, e.g. "health", "woocommerce", "performance".
	 *
	 * @return string
	 */
	public function key(): string;

	/**
	 * Run the scan and return zero or more findings.
	 *
	 * @param ScanContext $context Context with repositories and settings.
	 * @return ScanFinding[]|array<ScanFinding>
	 */
	public function run( ScanContext $context ): array;
}
