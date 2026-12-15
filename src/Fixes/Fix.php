<?php
/**
 * Fix contract.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Fixes;

defined( 'ABSPATH' ) || exit;

/**
 * A single, reversible auto-fix. Fixers must be idempotent-ish (no-op when
 * already applied) and must be able to roll themselves back.
 */
interface Fix {

	/**
	 * Unique fix id, e.g. "clean-expired-transients".
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Human title.
	 *
	 * @return string
	 */
	public function title(): string;

	/**
	 * Long description of what it does.
	 *
	 * @return string
	 */
	public function description(): string;

	/**
	 * Risk level: low|medium|high.
	 *
	 * @return string
	 */
	public function risk(): string;

	/**
	 * Whether this fix is safe to run with management auto-fix enabled.
	 *
	 * @return bool
	 */
	public function is_low_risk(): bool;

	/**
	 * Run the fix in dry-run mode: validate and report what WOULD happen.
	 *
	 * @param FixRequest $request Request.
	 * @return FixResult
	 */
	public function dry_run( FixRequest $request ): FixResult;

	/**
	 * Apply the fix for real (after backup by FixManager).
	 *
	 * @param FixRequest $request Request.
	 * @return FixResult
	 */
	public function apply( FixRequest $request ): FixResult;

	/**
	 * Roll back a previously applied fix.
	 *
	 * @param FixRequest $request Request.
	 * @return FixResult
	 */
	public function rollback( FixRequest $request ): FixResult;
}
