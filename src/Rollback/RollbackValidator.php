<?php
/**
 * Rollback Validator — validates snapshot integrity before rollback.
 *
 * @package SafeUpdateAI\Rollback
 */

declare(strict_types=1);

namespace SafeUpdateAI\Rollback;

use SafeUpdateAI\Logs\LogManager;

/**
 * Validates restore point snapshots before executing rollback.
 */
class RollbackValidator {

	/**
	 * Log manager.
	 *
	 * @var LogManager
	 */
	private LogManager $log;

	/**
	 * Constructor.
	 *
	 * @param LogManager $log Log manager.
	 */
	public function __construct( LogManager $log ) {
		$this->log = $log;
	}

	/**
	 * Validate a snapshot structure and data integrity.
	 *
	 * @param array<string,mixed> $snapshot The snapshot to validate.
	 *
	 * @return ValidationResult
	 */
	public function validate( array $snapshot ): ValidationResult {
		// Check snapshot version.
		if ( ! isset( $snapshot['version'] ) ) {
			return ValidationResult::invalid( 'Snapshot is missing version field.' );
		}

		// Check required fields.
		$required = [ 'captured_at', 'wp_version', 'php_version', 'plugin_states', 'theme_state', 'active_plugins' ];

		foreach ( $required as $field ) {
			if ( ! array_key_exists( $field, $snapshot ) ) {
				return ValidationResult::invalid( "Snapshot is missing required field: {$field}" );
			}
		}

		// Validate plugin states structure.
		if ( ! is_array( $snapshot['plugin_states'] ) ) {
			return ValidationResult::invalid( 'Invalid plugin_states structure in snapshot.' );
		}

		// Validate active plugins is array.
		if ( ! is_array( $snapshot['active_plugins'] ) ) {
			return ValidationResult::invalid( 'Invalid active_plugins structure in snapshot.' );
		}

		// Validate theme state.
		if ( ! is_array( $snapshot['theme_state'] ) ) {
			return ValidationResult::invalid( 'Invalid theme_state structure in snapshot.' );
		}

		// Check snapshot age — warn if older than 30 days (don't block rollback).
		$captured_at = strtotime( $snapshot['captured_at'] ?? '' );
		if ( $captured_at && ( time() - $captured_at ) > ( 30 * DAY_IN_SECONDS ) ) {
			$this->log->warning( 'Rolling back to a snapshot older than 30 days.', 'rollback' );
		}

		// Validate PHP compatibility.
		$snapshot_php = $snapshot['php_version'] ?? '';
		if ( $snapshot_php && version_compare( PHP_VERSION, $snapshot_php, '<' ) ) {
			$this->log->warning(
				"Current PHP (" . PHP_VERSION . ") is older than snapshot PHP ({$snapshot_php}).",
				'rollback'
			);
		}

		return ValidationResult::valid();
	}
}
