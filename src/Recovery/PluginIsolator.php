<?php
/**
 * Plugin Isolator â€” safely deactivates and restores plugins.
 *
 * Operates directly on the `active_plugins` WordPress option without
 * going through the normal deactivation flow. This ensures isolation
 * works even when the plugin causing the crash cannot be loaded.
 *
 * DESIGN PRINCIPLES:
 * - Direct wp_options manipulation (no WP_Filesystem, no admin API)
 * - Works during partial WordPress boot states
 * - No autoloader dependency
 * - Non-destructive (always tracks what was isolated for restoration)
 *
 * @package SafeUpdateAI\Recovery
 */

declare(strict_types=1);

namespace SafeUpdateAI\Recovery;

/**
 * Handles direct plugin activation state manipulation for recovery.
 *
 * Unlike deactivate_plugins() which runs deactivation hooks and
 * requires admin context, this isolator directly modifies the
 * active_plugins option â€” safe and deterministic under failure.
 */
class PluginIsolator {

	/**
	 * Option key for tracking the last safe-updated plugin.
	 *
	 * @var string
	 */
	public const LAST_UPDATE_KEY = 'SAFEUPDATE_last_update';

	/**
	 * Option key for tracking currently isolated plugin.
	 *
	 * @var string
	 */
	public const ISOLATED_KEY = 'SAFEUPDATE_isolated_plugin';

	/**
	 * Option key for the previously active plugins list (pre-isolation state).
	 *
	 * @var string
	 */
	public const PRE_ISOLATION_KEY = 'SAFEUPDATE_pre_isolation_plugins';

	/**
	 * Get the slug of the last updated plugin.
	 *
	 * @return string Plugin slug (e.g. 'woocommerce/woocommerce.php') or empty string.
	 */
	public static function getLastChangedPlugin(): string {
		try {
			return (string) get_option( self::LAST_UPDATE_KEY, '' );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * Record the most recently updated plugin.
	 *
	 * Called by UpdateOrchestrator before executing an update.
	 *
	 * @param string $plugin_slug Plugin file path relative to plugins dir.
	 * @return void
	 */
	public static function recordLastUpdate( string $plugin_slug ): void {
		try {
			update_option( self::LAST_UPDATE_KEY, sanitize_text_field( $plugin_slug ), false );
		} catch ( \Throwable $e ) {
			// Non-critical.
		}
	}

	/**
	 * Isolate a plugin by removing it from the active plugins list.
	 *
	 * Does NOT run the plugin's deactivation hook. This is intentional â€”
	 * the deactivation hook may cause further errors if the plugin is broken.
	 *
	 * @param string $plugin_slug Plugin file path (e.g. 'plugindir/plugin.php').
	 * @return bool True if isolation was performed successfully.
	 */
	public static function isolatePlugin( string $plugin_slug ): bool {
		if ( empty( $plugin_slug ) ) {
			return false;
		}

		try {
			$active = (array) get_option( 'active_plugins', [] );

			if ( ! in_array( $plugin_slug, $active, true ) ) {
				// Plugin is not active â€” nothing to isolate.
				return false;
			}

			// Store the pre-isolation state for safe restoration.
			update_option( self::PRE_ISOLATION_KEY, $active, false );
			update_option( self::ISOLATED_KEY, $plugin_slug, false );

			// Remove the plugin from active list.
			$updated = array_values( array_diff( $active, [ $plugin_slug ] ) );
			update_option( 'active_plugins', $updated );

			return true;

		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Restore a previously isolated plugin.
	 *
	 * Re-adds the plugin to the active_plugins list.
	 *
	 * @param string $plugin_slug Plugin file path to restore. If empty, uses stored isolated slug.
	 * @return bool True if the plugin was successfully restored.
	 */
	public static function restorePlugin( string $plugin_slug = '' ): bool {
		try {
			if ( empty( $plugin_slug ) ) {
				$plugin_slug = (string) get_option( self::ISOLATED_KEY, '' );
			}

			if ( empty( $plugin_slug ) ) {
				return false;
			}

			// Verify the plugin file still exists.
			$plugin_file = WP_PLUGIN_DIR . DIRECTORY_SEPARATOR . ltrim( $plugin_slug, '/\\' );
			if ( ! file_exists( $plugin_file ) ) {
				return false;
			}

			$active = (array) get_option( 'active_plugins', [] );

			if ( in_array( $plugin_slug, $active, true ) ) {
				// Already active.
				delete_option( self::ISOLATED_KEY );
				return true;
			}

			$active[] = $plugin_slug;
			update_option( 'active_plugins', array_values( array_unique( $active ) ) );
			delete_option( self::ISOLATED_KEY );

			return true;

		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Get the currently isolated plugin slug.
	 *
	 * @return string Plugin slug or empty string if none.
	 */
	public static function getIsolatedPlugin(): string {
		try {
			return (string) get_option( self::ISOLATED_KEY, '' );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * Check if a specific plugin is currently isolated.
	 *
	 * @param string $plugin_slug Plugin file path.
	 * @return bool
	 */
	public static function isIsolated( string $plugin_slug ): bool {
		return self::getIsolatedPlugin() === $plugin_slug;
	}

	/**
	 * Get all isolated plugins (future extension for multi-plugin isolation).
	 *
	 * @return array<string> List of isolated plugin slugs.
	 */
	public static function getIsolatedPlugins(): array {
		$isolated = self::getIsolatedPlugin();
		return $isolated ? [ $isolated ] : [];
	}
}
