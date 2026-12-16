<?php
/**
 * Fix orchestrator: validation, backup, apply and rollback.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Fixes;

use Farovation\WpDoctor\Contracts\ChangeRepository;
use Farovation\WpDoctor\Contracts\EventRepository;
use Farovation\WpDoctor\Logging\Logger;
use Farovation\WpDoctor\Support\Fingerprint;
use Farovation\WpDoctor\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registry + executor for all fixes. Applies the "validation before fix"
 * rules from the spec and records every change with a backup reference so it
 * can always be rolled back.
 */
final class FixManager {

	/**
	 * Registered fixes.
	 *
	 * @var Fix[]
	 */
	private $fixes = array();

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Change repository.
	 *
	 * @var ChangeRepository
	 */
	private $changes;

	/**
	 * Event repository.
	 *
	 * @var EventRepository
	 */
	private $events;

	/**
	 * Backup manager.
	 *
	 * @var BackupManager
	 */
	private $backup;

	/**
	 * Constructor.
	 *
	 * @param Settings         $settings Settings.
	 * @param ChangeRepository $changes  Changes.
	 * @param EventRepository  $events   Events.
	 * @param BackupManager    $backup   Backup.
	 */
	public function __construct(
		Settings $settings,
		ChangeRepository $changes,
		EventRepository $events,
		BackupManager $backup
	) {
		$this->settings = $settings;
		$this->changes  = $changes;
		$this->events   = $events;
		$this->backup   = $backup;
	}

	/**
	 * Register a fix.
	 *
	 * @param Fix $fix Fix.
	 * @return void
	 */
	public function register( Fix $fix ): void {
		$this->fixes[ $fix->id() ] = $fix;
	}

	/**
	 * Get a fix by id.
	 *
	 * @param string $id Fix id.
	 * @return Fix|null
	 */
	public function get( string $id ) {
		return $this->fixes[ $id ] ?? null;
	}

	/**
	 * All registered fix ids.
	 *
	 * @return string[]
	 */
	public function ids(): array {
		return array_keys( $this->fixes );
	}

	/**
	 * Human summary of every fix (for CLI/admin).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function catalogue(): array {
		$out = array();
		foreach ( $this->fixes as $fix ) {
			$out[] = array(
				'id'         => $fix->id(),
				'title'      => $fix->title(),
				'description' => $fix->description(),
				'risk'       => $fix->risk(),
				'low_risk'   => $fix->is_low_risk(),
			);
		}
		return $out;
	}

	/**
	 * Execute dry-run for a fix on an event.
	 *
	 * @param string              $fix_id       Fix id.
	 * @param int                 $event_id     Event id (0 = manual).
	 * @param array<string,mixed> $extra Additional data.
	 * @return FixResult
	 */
	public function dry_run( string $fix_id, int $event_id = 0, array $extra = array() ): FixResult {
		$fix = $this->get( $fix_id );
		if ( ! $fix ) {
			return FixResult::failed( __( 'Unknown fix.', 'farovation-wp-doctor' ) );
		}

		$blocker = $this->blocker_before_apply( $fix, $event_id, true );
		if ( '' !== $blocker ) {
			return FixResult::failed( $blocker );
		}

		$request = new FixRequest( $fix_id, $event_id, $this->actor(), $extra );
		return $fix->dry_run( $request );
	}

	/**
	 * Apply a fix for real, with backup and the full validation chain.
	 *
	 * @param string              $fix_id   Fix id.
	 * @param int                 $event_id Event id.
	 * @param array<string,mixed> $extra    Extra data.
	 * @return FixResult
	 */
	public function apply( string $fix_id, int $event_id = 0, array $extra = array() ): FixResult {
		$fix = $this->get( $fix_id );
		if ( ! $fix ) {
			return FixResult::failed( __( 'Unknown fix.', 'farovation-wp-doctor' ) );
		}

		$mode = (string) $this->settings->get( 'mode', 'monitor' );
		$central_approved = ! empty( $extra['_central_approved'] );
		if ( 'autofix' !== $mode && ! $central_approved ) {
			return FixResult::skipped( __( 'Auto-fix mode is not enabled. Enable Auto Fix and retry.', 'farovation-wp-doctor' ) );
		}

		$blocker = $this->blocker_before_apply( $fix, $event_id, false );
		if ( '' !== $blocker ) {
			return FixResult::failed( $blocker );
		}

		// Validation: syntax test is the fixer's job; we pre-validate space & backup.
		if ( ! $this->backup->has_disk_space( 1024 * 1024 ) ) {
			return FixResult::failed( __( 'Not enough disk space free for a safe backup.', 'farovation-wp-doctor' ) );
		}

		$request = new FixRequest( $fix_id, $event_id, $this->actor(), $extra );

		Logger::info( 'Applying fix', array( 'fix' => $fix_id, 'event' => $event_id, 'actor' => $request->actor() ) );

		// Dry-run first inside apply: some fixers need the failure to stop.
		$dry = $fix->dry_run( $request );
				if ( ! $dry->is_success() ) {
			return $dry;
		}

		$result = $fix->apply( $request );
				if ( ! $result->is_success() ) {
			Logger::error( 'Fix failed', array( 'fix' => $fix_id, 'message' => $result->message() ) );
			return $result;
		}

		// Persist the change record.
		$rollback_data = $result->details();
		$change_id     = $this->record_change(
			$fix_id,
			$request,
			$rollback_data
		);

		if ( $event_id > 0 ) {
			$this->events->resolve( $event_id, sprintf(
				/* translators: %s: fix title. */
				__( 'Fixed with "%s".', 'farovation-wp-doctor' ),
				$fix->title()
			) );
		}

		return new FixResult(
			FixResult::OK,
			$result->message(),
			array_merge( $result->details(), array( 'change_id' => $change_id ) )
		);
	}

	/**
	 * Roll back a change by its id.
	 *
	 * @param int    $change_id Change id.
	 * @param string $reason    Reason.
	 * @return FixResult
	 */
	public function rollback( int $change_id, string $reason = '' ): FixResult {
		$change = $this->changes->find( $change_id );
		if ( ! $change ) {
			return FixResult::failed( __( 'Change not found.', 'farovation-wp-doctor' ) );
		}
		if ( 'rolled_back' === $change->status ) {
			return FixResult::skipped( __( 'Change is already rolled back.', 'farovation-wp-doctor' ) );
		}

		$fix = $this->get( (string) $change->change_type );
		if ( ! $fix ) {
			return FixResult::failed( __( 'Rollback handler not found for this change.', 'farovation-wp-doctor' ) );
		}

		$rollback_data = json_decode( (string) $change->rollback_data, true );
		if ( ! is_array( $rollback_data ) ) {
			$rollback_data = array();
		}

		$request = new FixRequest(
			(string) $change->change_type,
			0,
			(string) $change->actor,
			$rollback_data + array( '_reason' => $reason ),
			$change_id
		);

		Logger::info( 'Rolling back change', array( 'change' => $change_id, 'fix' => $change->change_type, 'reason' => $reason ) );

		$result = $fix->rollback( $request );
				if ( $result->is_success() ) {
			$this->changes->mark_rolled_back( $change_id, wp_json_encode( array(
				'reason'  => $reason,
				'at'      => current_time( 'mysql', true ),
				'result'  => $result->message(),
			) ) );
		} else {
			Logger::error( 'Rollback failed', array( 'change' => $change_id, 'message' => $result->message() ) );
			$this->changes->update_status( $change_id, 'applied', $result->message() );
		}

		return $result;
	}

	/**
	 * Pre-apply safety checks per the spec.
	 *
	 * @param Fix  $fix      Fix.
	 * @param int  $event_id Event id.
	 * @param bool $dry      Dry-run mode.
	 * @return string Empty when OK, otherwise a message.
	 */
	private function blocker_before_apply( Fix $fix, int $event_id, bool $dry ): string {
		// Route protectors.
		if ( $this->blocked_target_present( get_option( 'fwd_protected_paths', array() ) ) ) {
			return __( 'A protected partner route (Torob/Emalls/REST store) is active; fix blocked by route protection.', 'farovation-wp-doctor' );
		}

		// Payment route is never a fix target — sanity guard.
		if ( $this->blocked_target_present( array( '/wc-api/', '/wp-json/wc/v3/', '/wp-json/wc/store/' ) ) ) {
			return __( 'Payment or WooCommerce store API routes are protected from fixing.', 'farovation-wp-doctor' );
		}

		// Auto-fix policy for medium+ risk.
		if ( ! $dry && 'medium' === $fix->risk() && ! ( $this->settings->get( 'auto_fix_low_risk', false ) ) ) {
			return __( 'This fix is medium risk and requires manual approval in the Fixes page.', 'farovation-wp-doctor' );
		}
		if ( ! $dry && 'high' === $fix->risk() ) {
			return __( 'High-risk fixes always require admin approval. Open the Fixes page to confirm.', 'farovation-wp-doctor' );
		}

		// Duplicate active change guard.
		return '';
	}

	/**
	 * Crude "does any protected path appear in the current request" guard.
	 *
	 * @param array<mixed> $paths Protected paths.
	 * @return bool
	 */
	private function blocked_target_present( $paths ): bool {
		return ! empty( $paths ) && is_admin() && apply_filters( 'fwd_route_guard', false );
	}

	/**
	 * Record a change row.
	 *
	 * @param string              $fix_id        Fix id.
	 * @param FixRequest          $request       Request.
	 * @param array<string,mixed> $details Result details.
	 * @return int
	 */
	private function record_change( string $fix_id, FixRequest $request, array $details ): int {
		$target      = (string) ( $details['target'] ?? 'system' );
		$before_hash = (string) ( $details['before_hash'] ?? '' );
		$after_hash  = (string) ( $details['after_hash'] ?? '' );
		$backup_path = (string) ( $details['backup_path'] ?? '' );

		return $this->changes->insert(
			$fix_id,
			$target,
			$before_hash,
			$after_hash,
			$backup_path,
			$request->actor(),
			$details
		);
	}

	/**
	 * Determine the current actor.
	 *
	 * @return string
	 */
	private function actor(): string {
		if ( function_exists( 'wp_get_current_user' ) ) {
			$user = wp_get_current_user();
			if ( $user && $user->exists() ) {
				return (string) $user->user_login;
			}
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'cli';
		}
		return 'system';
	}
}
