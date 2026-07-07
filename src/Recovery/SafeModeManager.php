<?php
/**
 * Safe Mode Manager â€” orchestrates recovery mode entry/exit.
 *
 * When safe mode is entered:
 * 1. Sets the recovery_mode flag in wp_options
 * 2. Isolates the last updated plugin (if one is tracked)
 * 3. Records the event for the admin UI
 *
 * Safe mode persists across page loads and must be explicitly exited.
 * It is displayed as a banner in the admin via layout.php.
 *
 * @package SafeUpdateAI\Recovery
 */

declare(strict_types=1);

namespace SafeUpdateAI\Recovery;

/**
 * Manages the plugin's safe/recovery mode state.
 *
 * DESIGN PRINCIPLES:
 * - Relies only on wp_options (no custom tables)
 * - Works in pre-admin boot context
 * - Always degrades gracefully on exceptions
 * - Records events for admin visibility
 */
class SafeModeManager {

	/**
	 * Option key for the safe mode flag.
	 *
	 * @var string
	 */
	public const MODE_OPTION = 'SAFEUPDATE_recovery_mode';

	/**
	 * Option key for safe mode entry timestamp.
	 *
	 * @var string
	 */
	public const ENTERED_AT_OPTION = 'SAFEUPDATE_recovery_entered_at';

	/**
	 * Option key for the reason safe mode was entered.
	 *
	 * @var string
	 */
	public const REASON_OPTION = 'SAFEUPDATE_recovery_reason';

	/**
	 * Enter safe mode and optionally isolate the last updated plugin.
	 *
	 * @param string $reason  Human-readable reason for entering safe mode.
	 * @param bool   $isolate Whether to isolate the last updated plugin.
	 * @return bool True if safe mode was entered successfully.
	 */
	public static function enterSafeMode( string $reason = 'Manual activation', bool $isolate = true ): bool {
		try {
			update_option( self::MODE_OPTION, true, false );
			update_option( self::ENTERED_AT_OPTION, current_time( 'mysql' ), false );
			update_option( self::REASON_OPTION, sanitize_text_field( $reason ), false );

			$isolated_plugin = '';

			if ( $isolate ) {
				$last_plugin = PluginIsolator::getLastChangedPlugin();
				if ( $last_plugin ) {
					$success = PluginIsolator::isolatePlugin( $last_plugin );
					if ( $success ) {
						$isolated_plugin = $last_plugin;
					}
				}
			}

			// Record in log if LogManager is available.
			self::logEvent(
				sprintf(
					'Safe mode entered. Reason: %s. Isolated: %s',
					$reason,
					$isolated_plugin ?: 'none'
				)
			);

			return true;

		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Exit safe mode and restore any isolated plugins.
	 *
	 * @return bool True if safe mode was exited successfully.
	 */
	public static function exitSafeMode(): bool {
		try {
			$isolated = PluginIsolator::getIsolatedPlugin();

			if ( $isolated ) {
				PluginIsolator::restorePlugin( $isolated );
			}

			delete_option( self::MODE_OPTION );
			delete_option( self::ENTERED_AT_OPTION );
			delete_option( self::REASON_OPTION );

			// Also reset crash counter.
			CrashDetector::resetCrashCount();

			self::logEvent(
				sprintf(
					'Safe mode exited. Restored plugin: %s',
					$isolated ?: 'none'
				)
			);

			return true;

		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Check if safe mode is currently active.
	 *
	 * @return bool
	 */
	public static function isInSafeMode(): bool {
		try {
			return (bool) get_option( self::MODE_OPTION, false );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Get full safe mode status information.
	 *
	 * @return array{
	 *   active: bool,
	 *   entered_at: string,
	 *   reason: string,
	 *   isolated_plugin: string,
	 *   crash_count: int
	 * }
	 */
	public static function getSafeModeInfo(): array {
		try {
			return [
				'active'          => self::isInSafeMode(),
				'entered_at'      => (string) get_option( self::ENTERED_AT_OPTION, '' ),
				'reason'          => (string) get_option( self::REASON_OPTION, '' ),
				'isolated_plugin' => PluginIsolator::getIsolatedPlugin(),
				'crash_count'     => CrashDetector::getCrashCount(),
			];
		} catch ( \Throwable $e ) {
			return [
				'active'          => false,
				'entered_at'      => '',
				'reason'          => '',
				'isolated_plugin' => '',
				'crash_count'     => 0,
			];
		}
	}

	/**
	 * Get deterministic recovery step suggestions based on current state.
	 *
	 * @return array<string> Ordered list of recovery steps.
	 */
	public static function getSuggestedRecoverySteps(): array {
		$isolated = PluginIsolator::getIsolatedPlugin();
		$steps    = [];

		if ( $isolated ) {
			$steps[] = sprintf( 'Plugin "%s" has been temporarily deactivated.', $isolated );
			$steps[] = 'Verify your site is now accessible and functioning normally.';
			$steps[] = 'If the site is stable, consider permanently removing or replacing this plugin.';
			$steps[] = 'If the site is still broken, check for other recently updated plugins or themes.';
			$steps[] = 'Use the Restore Points page to roll back to a known-good state.';
		} else {
			$steps[] = 'No plugin has been automatically isolated.';
			$steps[] = 'Check the Activity Logs page for recent errors.';
			$steps[] = 'Use the Restore Points page to roll back to a pre-update state.';
			$steps[] = 'Manually deactivate recently updated plugins one at a time to identify the cause.';
		}

		$steps[] = 'After resolving the issue, click "Exit Safe Mode" to restore normal operation.';

		return $steps;
	}

	/**
	 * Log a safe mode event using WordPress error_log as fallback.
	 *
	 * Uses LogManager if available; falls back to error_log for pre-boot context.
	 *
	 * @param string $message Event message.
	 * @return void
	 */
	private static function logEvent( string $message ): void {
		try {
			// Attempt to use the full LogManager if the container is available.
			if ( class_exists( '\SafeUpdateAI\Core\Plugin' )
				 && method_exists( '\SafeUpdateAI\Core\Plugin', 'getContainer' ) ) {
				$container = \SafeUpdateAI\Core\Plugin::getContainer();
				if ( $container && $container->has( \SafeUpdateAI\Logs\LogManager::class ) ) {
					$container->make( \SafeUpdateAI\Logs\LogManager::class )
						->info( $message, 'recovery' );
					return;
				}
			}
		} catch ( \Throwable $e ) {
			// Fall through to error_log.
		}

		// Fallback: use WordPress error_log so the event is never silently lost.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( '[SafeUpdate AI Recovery] ' . $message );
	}
}
