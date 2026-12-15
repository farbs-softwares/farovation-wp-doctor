<?php
/**
 * Event model interface.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Contracts;

/**
 * Represents one detected problem on the site.
 */
interface Event {

	/**
	 * Unique id (DB row id) or null for an unsaved event.
	 *
	 * @return int|null
	 */
	public function id();

	/**
	 * Event type, e.g. "health/debug_enabled".
	 *
	 * @return string
	 */
	public function type(): string;

	/**
	 * Severity: critical|high|medium|low|info.
	 *
	 * @return string
	 */
	public function severity(): string;

	/**
	 * Stable fingerprint used for de-duplication.
	 *
	 * @return string
	 */
	public function fingerprint(): string;

	/**
	 * Short human title.
	 *
	 * @return string
	 */
	public function title(): string;

	/**
	 * Longer prose summary.
	 *
	 * @return string
	 */
	public function summary(): string;

	/**
	 * Evidence as key/value data.
	 *
	 * @return array<string,mixed>
	 */
	public function evidence(): array;

	/**
	 * Recommended action data.
	 *
	 * @return array<string,mixed>
	 */
	public function recommendation(): array;
}
