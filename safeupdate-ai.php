<?php
/**
 * Plugin Name:       SafeUpdate AI
 * Plugin URI:        https://kunalpareek.in/#safeupdateai
 * Description:       Professional WordPress maintenance intelligence, plugin conflict detection, rollback recovery, and safe update management platform.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Kunal Pareek
 * Author URI:        https://kunalpareek.in
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       safeupdate
 * Domain Path:       /languages
 * Network:           false
 * Update URI:        false
 *
 * @package SafeUpdateAI
 *
 * SafeUpdate AI is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * any later version.
 *
 * SafeUpdate AI is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */

declare(strict_types=1);

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin version constant.
define( 'SAFEUPDATE_VERSION', '1.0.0' );
define( 'SAFEUPDATE_MINIMUM_PHP', '8.0' );
define( 'SAFEUPDATE_MINIMUM_WP', '6.0' );
define( 'SAFEUPDATE_PLUGIN_FILE', __FILE__ );
define( 'SAFEUPDATE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SAFEUPDATE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SAFEUPDATE_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'SAFEUPDATE_ASSETS_DIR', SAFEUPDATE_PLUGIN_DIR . 'assets/' );
define( 'SAFEUPDATE_ASSETS_URL', SAFEUPDATE_PLUGIN_URL . 'assets/' );

/**
 * Verify environment compatibility before bootstrapping.
 *
 * Checks PHP version and WordPress version requirements.
 *
 * @return bool True if environment is compatible, false otherwise.
 */
function safeupdate_check_requirements(): bool {
	if ( version_compare( PHP_VERSION, SAFEUPDATE_MINIMUM_PHP, '<' ) ) {
		add_action(
			'admin_notices',
			static function () {
				$message = sprintf(
					/* translators: 1: Plugin name, 2: Required PHP version, 3: Current PHP version */
					__( '<strong>%1$s</strong> requires PHP %2$s or higher. Your current PHP version is %3$s. Please upgrade PHP to use this plugin.', 'safeupdate' ),
					'SafeUpdate AI',
					SAFEUPDATE_MINIMUM_PHP,
					PHP_VERSION
				);
				printf( '<div class="notice notice-error"><p>%s</p></div>', wp_kses_post( $message ) );
			}
		);
		return false;
	}

	global $wp_version;
	if ( version_compare( $wp_version, SAFEUPDATE_MINIMUM_WP, '<' ) ) {
		add_action(
			'admin_notices',
			static function () use ( $wp_version ) {
				$message = sprintf(
					/* translators: 1: Plugin name, 2: Required WP version, 3: Current WP version */
					__( '<strong>%1$s</strong> requires WordPress %2$s or higher. Your current version is %3$s.', 'safeupdate' ),
					'SafeUpdate AI',
					SAFEUPDATE_MINIMUM_WP,
					$wp_version
				);
				printf( '<div class="notice notice-error"><p>%s</p></div>', wp_kses_post( $message ) );
			}
		);
		return false;
	}

	return true;
}

/**
 * Load Composer autoloader.
 *
 * Handles missing autoloader gracefully to avoid white screen of death.
 *
 * @return bool True if autoloader loaded successfully.
 */
function safeupdate_load_autoloader(): bool {
	$autoloader = SAFEUPDATE_PLUGIN_DIR . 'vendor/autoload.php';

	if ( ! file_exists( $autoloader ) ) {
		add_action(
			'admin_notices',
			static function () {
				$message = sprintf(
					/* translators: %s: Plugin name */
					__( '<strong>%s</strong>: Composer dependencies are missing. Please run <code>composer install</code> in the plugin directory.', 'safeupdate' ),
					'SafeUpdate AI'
				);
				printf( '<div class="notice notice-error"><p>%s</p></div>', wp_kses_post( $message ) );
			}
		);
		return false;
	}

	require_once $autoloader;
	return true;
}

/**
 * Bootstrap the plugin.
 *
 * Entry point for the plugin. Initializes the service container and
 * registers all plugin hooks.
 *
 * @return void
 */
function safeupdate_bootstrap(): void {
	if ( ! safeupdate_check_requirements() ) {
		return;
	}

	if ( ! safeupdate_load_autoloader() ) {
		return;
	}

	// Initialize the main plugin instance via the service container.
	try {
		$container = \SafeUpdateAI\Core\Container::getInstance();
		$container->bootstrap();

		$plugin = $container->make( \SafeUpdateAI\Core\Plugin::class );
		$plugin->init();
	} catch ( \Throwable $e ) {
		// Log to WordPress debug log if available.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[SafeUpdate AI] Bootstrap error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() );
		}

		add_action(
			'admin_notices',
			static function () use ( $e ) {
				if ( ! current_user_can( 'manage_options' ) ) {
					return;
				}
				$message = sprintf(
					/* translators: %s: Error message */
					__( '<strong>SafeUpdate AI</strong> encountered an initialization error: %s', 'safeupdate' ),
					esc_html( $e->getMessage() )
				);
				printf( '<div class="notice notice-error"><p>%s</p></div>', wp_kses_post( $message ) );
			}
		);
	}
}

// ── Layer 1: Recovery Bootstrap ───────────────────────────────────────────────
// Load and initialize the ultra-lightweight recovery layer BEFORE plugins_loaded.
// This runs on muplugins_loaded (priority 1), detects crash loops, and enters
// safe mode automatically — all without depending on the Composer autoloader.
require_once SAFEUPDATE_PLUGIN_DIR . 'src/Recovery/RecoveryBootstrap.php';
\SafeUpdateAI\Recovery\RecoveryBootstrap::initialize();

// ── Activation / Deactivation Hooks ──────────────────────────────────────────
register_activation_hook( __FILE__, [ \SafeUpdateAI\Core\Activator::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ \SafeUpdateAI\Core\Deactivator::class, 'deactivate' ] );

// ── Layer 2: Main Application Bootstrap ──────────────────────────────────────
// Full plugin stack initializes on plugins_loaded. If this layer crashes,
// Layer 1 (RecoveryBootstrap) remains active and can recover on the next load.
add_action( 'plugins_loaded', 'safeupdate_bootstrap', 10 );
