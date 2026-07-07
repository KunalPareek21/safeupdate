<?php
/**
 * Crash Detector â€” detects fatal crash loops using transients.
 *
 * Tracks consecutive page load failures by counting requests that
 * do not complete successfully (i.e., the counter is not reset).
 *
 * Uses WordPress transients (not custom DB tables) so it works
 * even when the plugin's custom tables are unavailable.
 *
 * @package SafeUpdateAI\Recovery
 */

declare(strict_types=1);

namespace SafeUpdateAI\Recovery;

/**
 * Detects repeated crash loops before full plugin initialization.
 *
 * DESIGN PRINCIPLES:
 * - No autoloader dependency (can be required directly)
 * - No custom DB tables (uses transients + wp_options)
 * - No thrown exceptions (all wrapped in try/catch)
 * - Must survive partial WordPress boot states
 */
class CrashDetector {

	/**
	 * WordPress transient key for crash count.
	 *
	 * @var string
	 */
	public const TRANSIENT_KEY = 'SAFEUPDATE_crash_count';

	/**
	 * WordPress option key for crash count (fallback when transients unavailable).
	 *
	 * @var string
	 */
	public const OPTION_KEY = 'SAFEUPDATE_crash_count_fallback';

	/**
	 * Number of consecutive failures before declaring a crash loop.
	 *
	 * @var int
	 */
	public const CRASH_THRESHOLD = 3;

	/**
	 * Transient expiry in seconds (1 hour â€” resets if site goes quiet).
	 *
	 * @var int
	 */
	public const TRANSIENT_EXPIRY = HOUR_IN_SECONDS;

	/**
	 * Increment the crash counter.
	 *
	 * Called at the start of each admin page load, before full plugin init.
	 * If the page loads successfully, resetCrashCount() will reduce this.
	 *
	 * @return int The new crash count.
	 */
	public static function incrementCrashCount(): int {
		try {
			$count = self::getCrashCount() + 1;
			self::storeCrashCount( $count );
			return $count;
		} catch ( \Throwable $e ) {
			return 0;
		}
	}

	/**
	 * Reset the crash counter after a successful page load.
	 *
	 * Called from admin_init hook on successful load.
	 *
	 * @return void
	 */
	public static function resetCrashCount(): void {
		try {
			delete_transient( self::TRANSIENT_KEY );
			delete_option( self::OPTION_KEY );
		} catch ( \Throwable $e ) {
			// Silently fail â€” not critical.
		}
	}

	/**
	 * Get the current crash count.
	 *
	 * @return int
	 */
	public static function getCrashCount(): int {
		try {
			$count = get_transient( self::TRANSIENT_KEY );

			if ( false === $count ) {
				// Transient expired or never set â€” also try the option fallback.
				$count = get_option( self::OPTION_KEY, 0 );
			}

			return max( 0, (int) $count );
		} catch ( \Throwable $e ) {
			return 0;
		}
	}

	/**
	 * Check if a crash loop has been detected.
	 *
	 * @return bool True if crash count >= threshold.
	 */
	public static function isCrashLoopDetected(): bool {
		return self::getCrashCount() >= self::CRASH_THRESHOLD;
	}

	/**
	 * Store the crash count in both transient and option (resilience).
	 *
	 * @param int $count Count to store.
	 * @return void
	 */
	private static function storeCrashCount( int $count ): void {
		set_transient( self::TRANSIENT_KEY, $count, self::TRANSIENT_EXPIRY );
		// Option fallback in case object cache flushes transients.
		update_option( self::OPTION_KEY, $count, false );
	}
}
