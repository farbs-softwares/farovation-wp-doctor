<?php
/**
 * Scan finding value object.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value object produced by a scanner. The ScanManager converts
 * findings into persisted events via the EventRepository.
 */
final class ScanFinding {

	/**
	 * Event type, e.g. "health/autoload_too_large".
	 *
	 * @var string
	 */
	private $type;

	/**
	 * Severity level.
	 *
	 * @var string
	 */
	private $severity;

	/**
	 * Fingerprint key parts.
	 *
	 * @var array<mixed>
	 */
	private $fingerprint_parts;

	/**
	 * Title.
	 *
	 * @var string
	 */
	private $title;

	/**
	 * Summary.
	 *
	 * @var string
	 */
	private $summary;

	/**
	 * Evidence.
	 *
	 * @var array<string,mixed>
	 */
	private $evidence;

	/**
	 * Recommendation.
	 *
	 * @var array<string,mixed>
	 */
	private $recommendation;

	/**
	 * Constructor.
	 *
	 * @param string              $type              Event type.
	 * @param string              $severity          Severity.
	 * @param array<mixed>        $fingerprint_parts Fingerprint parts.
	 * @param string              $title             Title.
	 * @param string              $summary           Summary.
	 * @param array<string,mixed> $evidence          Evidence.
	 * @param array<string,mixed> $recommendation    Recommendation.
	 */
	public function __construct(
		string $type,
		string $severity,
		array $fingerprint_parts,
		string $title,
		string $summary,
		array $evidence = array(),
		array $recommendation = array()
	) {
		$this->type              = $type;
		$this->severity          = $severity;
		$this->fingerprint_parts = $fingerprint_parts;
		$this->title             = $title;
		$this->summary           = $summary;
		$this->evidence          = $evidence;
		$this->recommendation    = $recommendation;
	}

	/**
	 * Event type.
	 *
	 * @return string
	 */
	public function type(): string {
		return $this->type;
	}

	/**
	 * Severity.
	 *
	 * @return string
	 */
	public function severity(): string {
		return $this->severity;
	}

	/**
	 * Fingerprint parts.
	 *
	 * @return array<mixed>
	 */
	public function fingerprint_parts(): array {
		return $this->fingerprint_parts;
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function title(): string {
		return $this->title;
	}

	/**
	 * Summary.
	 *
	 * @return string
	 */
	public function summary(): string {
		return $this->summary;
	}

	/**
	 * Evidence.
	 *
	 * @return array<string,mixed>
	 */
	public function evidence(): array {
		return $this->evidence;
	}

	/**
	 * Recommendation.
	 *
	 * @return array<string,mixed>
	 */
	public function recommendation(): array {
		return $this->recommendation;
	}
}
