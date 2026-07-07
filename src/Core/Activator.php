<?php
/**
 * Plugin Activator â€” runs on plugin activation.
 *
 * Creates database tables, sets default options, and validates environment.
 *
 * @package SafeUpdateAI\Core
 */

declare(strict_types=1);

namespace SafeUpdateAI\Core;

use SafeUpdateAI\Database\DatabaseManager;

/**
 * Handles plugin activation tasks.
 */
class Activator {

	/**
	 * Run activation tasks.
	 *
	 * Called by register_activation_hook().
	 *
	 * @param bool $network_wide Whether the plugin is being activated network-wide.
	 *
	 * @return void
	 */
	public static function activate( bool $network_wide = false ): void {
		// Check minimum PHP version.
		if ( version_compare( PHP_VERSION, SAFEUPDATE_MINIMUM_PHP, '<' ) ) {
			wp_die(
				esc_html(
					sprintf(
						/* translators: 1: Required PHP version, 2: Current PHP version */
						__( 'SafeUpdate AI requires PHP %1$s or higher. Your server is running PHP %2$s.', 'safeupdate' ),
						SAFEUPDATE_MINIMUM_PHP,
						PHP_VERSION
					)
				),
				esc_html__( 'Plugin Activation Error', 'safeupdate' ),
				[ 'back_link' => true ]
			);
		}

		// Ensure autoloader is loaded for activation context.
		$autoloader = SAFEUPDATE_PLUGIN_DIR . 'vendor/autoload.php';
		if ( file_exists( $autoloader ) ) {
			require_once $autoloader;
		}

		if ( $network_wide && is_multisite() ) {
			static::activateNetworkWide();
		} else {
			static::activateSingleSite();
		}

		// Flush rewrite rules after activation.
		flush_rewrite_rules();
	}

	/**
	 * Activate for a single site.
	 *
	 * @return void
	 */
	private static function activateSingleSite(): void {
		static::createTables();
		static::setDefaultOptions();
		static::scheduleEvents();
		update_option( 'SAFEUPDATE_activated_at', current_time( 'mysql' ) );
		update_option( 'SAFEUPDATE_version', SAFEUPDATE_VERSION );
	}

	/**
	 * Activate across all network sites.
	 *
	 * @return void
	 */
	private static function activateNetworkWide(): void {
		if ( ! is_multisite() ) {
			static::activateSingleSite();
			return;
		}

		$sites = get_sites( [ 'number' => 1000 ] );

		foreach ( $sites as $site ) {
			switch_to_blog( (int) $site->blog_id );
			static::activateSingleSite();
			restore_current_blog();
		}
	}

	/**
	 * Create all required database tables.
	 *
	 * @return void
	 */
	private static function createTables(): void {
		$db = new DatabaseManager();
		$db->createTables();
	}

	/**
	 * Set default plugin options on first activation.
	 *
	 * @return void
	 */
	private static function setDefaultOptions(): void {
		$defaults = [
			'SAFEUPDATE_settings' => [
				'auto_create_restore_points' => true,
				'auto_rollback_on_failure'   => false,
				'max_restore_points'         => 10,
				'conflict_scan_on_update'    => true,
				'email_notifications'        => true,
				'notification_email'         => get_option( 'admin_email' ),
				'log_retention_days'         => 30,
				'ai_enabled'                 => false,
				'ai_provider'                => '',
				'ai_model'                   => '',
				'ai_daily_limit'             => 100,
				'ai_timeout'                 => 30,
			],
		];

		foreach ( $defaults as $option_name => $default_value ) {
			// Only set if not already set (preserves existing settings on re-activation).
			if ( false === get_option( $option_name ) ) {
				update_option( $option_name, $default_value );
			}
		}
	}

	/**
	 * Schedule background cron events.
	 *
	 * @return void
	 */
	private static function scheduleEvents(): void {
		if ( ! wp_next_scheduled( 'SAFEUPDATE_daily_scan' ) ) {
			wp_schedule_event( time(), 'daily', 'SAFEUPDATE_daily_scan' );
		}

		if ( ! wp_next_scheduled( 'SAFEUPDATE_health_check' ) ) {
			wp_schedule_event( time(), 'twicedaily', 'SAFEUPDATE_health_check' );
		}

		if ( ! wp_next_scheduled( 'SAFEUPDATE_cleanup' ) ) {
			wp_schedule_event( time(), 'weekly', 'SAFEUPDATE_cleanup' );
		}
	}
}
