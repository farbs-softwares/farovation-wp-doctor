<?php
/**
 * Fix result value object.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Fixes;

defined( 'ABSPATH' ) || exit;

/**
 * Outcome of a dry-run, apply or rollback operation.
 */
final class FixResult {

	const OK      = 'ok';
	const DRY     = 'dry';
	const FAILED  = 'failed';
	const SKIPPED = 'skipped';

	/**
	 * Status: ok|dry|failed|skipped.
	 *
	 * @var string
	 */
	private $status;

	/**
	 * Human message.
	 *
	 * @var string
	 */
	private $message;

	/**
	 * Machine-readable details.
	 *
	 * @var array<string,mixed>
	 */
	private $details;

	/**
	 * Constructor.
	 *
	 * @param string              $status  Status.
	 * @param string              $message Message.
	 * @param array<string,mixed> $details Details.
	 */
	public function __construct( string $status, string $message = '', array $details = array() ) {
		$this->status  = in_array( $status, array( self::OK, self::DRY, self::FAILED, self::SKIPPED ), true ) ? $status : self::FAILED;
		$this->message = $message;
		$this->details = $details;
	}

	/**
	 * Whether the operation succeeded (not failed).
	 *
	 * @return bool
	 */
		public function is_success(): bool {
		return in_array( $this->status, array( self::OK, self::DRY ), true );
	}

	/**
	 * Status.
	 *
	 * @return string
	 */
	public function status(): string {
		return $this->status;
	}

	/**
	 * Message.
	 *
	 * @return string
	 */
	public function message(): string {
		return $this->message;
	}

	/**
	 * Details.
	 *
	 * @return array<string,mixed>
	 */
	public function details(): array {
		return $this->details;
	}

	/**
	 * Convenience factory for success.
	 *
	 * @param string $message Message.
	 * @return self
	 */
	public static function ok( string $message ): self {
		return new self( self::OK, $message );
	}

	/**
	 * Convenience factory for dry-run.
	 *
	 * @param string $message Message.
	 * @return self
	 */
	public static function dry( string $message ): self {
		return new self( self::DRY, $message );
	}

	/**
	 * Convenience factory for failure.
	 *
	 * @param string $message Message.
	 * @return self
	 */
	public static function failed( string $message ): self {
		return new self( self::FAILED, $message );
	}

	/**
	 * Convenience factory for skipped.
	 *
	 * @param string $message Message.
	 * @return self
	 */
	public static function skipped( string $message ): self {
		return new self( self::SKIPPED, $message );
	}

		/**
		 * Return a new result carrying detailed backup metadata so the caller
		 * (FixManager) can record rollback data. Chainable variant of ok().
		 *
		 * @param string $backup_path Backup file path.
		 * @param int    $affected    Rows/items affected.
		 * @return self
		 */
			public function details_with_backup( string $backup_path, int $affected ): self {
				return new self(
					$this->status,
					$this->message,
					array_merge( $this->details, array( 'backup_path' => $backup_path, 'affected' => $affected ) )
				);
			}
}
