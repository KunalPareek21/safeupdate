<?php
/**
 * Plugin Deactivator.
 *
 * @package SafeUpdateAI\Core
 */

declare(strict_types=1);

namespace SafeUpdateAI\Core;

/**
 * Handles plugin deactivation tasks.
 *
 * NOTE: Does NOT delete data on deactivation â€” only uninstall.php does that.
 * This preserves user data when users temporarily deactivate the plugin.
 */
class Deactivator {

	/**
	 * Run deactivation tasks.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		// Clear scheduled cron events.
		$events = [
			'SAFEUPDATE_daily_scan',
			'SAFEUPDATE_health_check',
		];

		foreach ( $events as $event ) {
			$timestamp = wp_next_scheduled( $event );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, $event );
			}
		}

		// Flush rewrite rules.
		flush_rewrite_rules();
	}
}
