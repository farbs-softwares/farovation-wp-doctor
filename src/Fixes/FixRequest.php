<?php
/**
 * Fix request value object.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Fixes;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable request payload handed to a fixer. Describes the event being
 * addressed and the actor.
 */
final class FixRequest {

	/**
	 * Fix id.
	 *
	 * @var string
	 */
	private $fix_id;

	/**
	 * Target event id (0 for manual fixes).
	 *
	 * @var int
	 */
	private $event_id;

	/**
	 * Actor login or "system".
	 *
	 * @var string
	 */
	private $actor;

	/**
	 * Extra data passed from the event evidence.
	 *
	 * @var array<string,mixed>
	 */
	private $data;

	/**
	 * Change id of a prior application (for rollback).
	 *
	 * @var int
	 */
	private $change_id;

	/**
	 * Constructor.
	 *
	 * @param string              $fix_id    Fix id.
	 * @param int                 $event_id  Event id.
	 * @param string              $actor     Actor.
	 * @param array<string,mixed> $data      Extra data.
	 * @param int                 $change_id Change id.
	 */
	public function __construct(
		string $fix_id,
		int $event_id = 0,
		string $actor = 'system',
		array $data = array(),
		int $change_id = 0
	) {
		$this->fix_id    = $fix_id;
		$this->event_id  = $event_id;
		$this->actor     = $actor;
		$this->data      = $data;
		$this->change_id = $change_id;
	}

	/**
	 * Fix id.
	 *
	 * @return string
	 */
	public function fix_id(): string {
		return $this->fix_id;
	}

	/**
	 * Event id.
	 *
	 * @return int
	 */
	public function event_id(): int {
		return $this->event_id;
	}

	/**
	 * Actor.
	 *
	 * @return string
	 */
	public function actor(): string {
		return $this->actor;
	}

	/**
	 * Data array.
	 *
	 * @return array<string,mixed>
	 */
	public function data(): array {
		return $this->data;
	}

	/**
	 * Change id.
	 *
	 * @return int
	 */
	public function change_id(): int {
		return $this->change_id;
	}
}
