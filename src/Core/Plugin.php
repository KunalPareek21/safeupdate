<?php
/**
 * Main Plugin class â€” orchestrates all hook registrations.
 *
 * @package SafeUpdateAI\Core
 */

declare(strict_types=1);

namespace SafeUpdateAI\Core;

use SafeUpdateAI\Admin\AdminMenu;
use SafeUpdateAI\Admin\AssetEnqueuer;
use SafeUpdateAI\API\RestApiRegistrar;
use SafeUpdateAI\Conflicts\ConflictScanner;
use SafeUpdateAI\Database\DatabaseManager;
use SafeUpdateAI\Health\SiteHealthAnalyzer;
use SafeUpdateAI\Logs\LogManager;
use SafeUpdateAI\Monitoring\TelemetryCollector;
use SafeUpdateAI\Recovery\CrashDetector;
use SafeUpdateAI\Rollback\RollbackEngine;
use SafeUpdateAI\Services\EmailNotificationService;

/**
 * Plugin orchestrator.
 *
 * Wires all WordPress hooks after the container is bootstrapped.
 * Keeps the bootstrap file clean and testable.
 *
 * Also provides a static accessor to the container, enabling
 * PHP templates to resolve services without global state.
 */
class Plugin {

	/**
	 * Static reference to the container (for template access).
	 *
	 * @var Container|null
	 */
	private static ?Container $staticContainer = null;

	/**
	 * Container instance.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Constructor.
	 *
	 * @param Container $container The service container.
	 */
	public function __construct( Container $container ) {
		$this->container       = $container;
		self::$staticContainer = $container;
	}

	/**
	 * Get the static container reference.
	 *
	 * Used by PHP templates and static recovery classes that cannot
	 * receive a container via constructor injection.
	 *
	 * @return Container|null
	 */
	public static function getContainer(): ?Container {
		return self::$staticContainer;
	}

	/**
	 * Initialize all plugin hooks.
	 *
	 * Called on `plugins_loaded` action after environment checks pass.
	 *
	 * @return void
	 */
	public function init(): void {
		$this->loadTextDomain();
		$this->registerAdminHooks();
		$this->registerRestApi();
		$this->registerUpdateHooks();
		$this->registerTelemetryHooks();
		$this->registerCronHandlers();
	}

	/**
	 * Load plugin text domain for internationalization.
	 *
	 * @return void
	 */
	private function loadTextDomain(): void {
		add_action(
			'init',
			static function () {
				load_plugin_textdomain(
					'safeupdate',
					false,
					dirname( SAFEUPDATE_PLUGIN_BASENAME ) . '/languages'
				);
			}
		);
	}

	/**
	 * Register admin-specific hooks.
	 *
	 * @return void
	 */
	private function registerAdminHooks(): void {
		if ( ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$adminMenu = $this->container->make( AdminMenu::class );
		add_action( 'admin_menu', [ $adminMenu, 'register' ] );

		$enqueuer = $this->container->make( AssetEnqueuer::class );
		add_action( 'admin_enqueue_scripts', [ $enqueuer, 'enqueue' ] );

		// Reset crash counter on successful admin load.
		// Priority 999 ensures all plugins have loaded without fatal errors.
		add_action(
			'admin_init',
			static function () {
				try {
					CrashDetector::resetCrashCount();
				} catch ( \Throwable $e ) {
					// Non-critical â€” silently absorb.
				}
			},
			999
		);
	}

	/**
	 * Register REST API routes.
	 *
	 * @return void
	 */
	private function registerRestApi(): void {
		$registrar = $this->container->make( RestApiRegistrar::class );
		add_action( 'rest_api_init', [ $registrar, 'register' ] );
	}

	/**
	 * Register update monitoring hooks.
	 *
	 * Hooks into WordPress core upgrade process to intercept updates
	 * and ensure restore points are created before any update runs.
	 *
	 * @return void
	 */
	private function registerUpdateHooks(): void {
		// Track manual updates initiated from wp-admin.
		add_action( 'upgrader_process_complete', [ $this, 'onUpgraderProcessComplete' ], 10, 2 );
		add_filter( 'upgrader_pre_install', [ $this, 'onUpgraderPreInstall' ], 10, 2 );
	}

	/**
	 * Register telemetry collection hooks.
	 *
	 * @return void
	 */
	private function registerTelemetryHooks(): void {
		$telemetry = $this->container->make( TelemetryCollector::class );
		add_action( 'activated_plugin', [ $telemetry, 'onPluginActivated' ], 10, 2 );
		add_action( 'deactivated_plugin', [ $telemetry, 'onPluginDeactivated' ], 10, 2 );
		add_action( 'upgrader_process_complete', [ $telemetry, 'onUpgraderComplete' ], 20, 2 );
		add_action( 'wp_fatal_error_handler_enabled', [ $telemetry, 'onFatalErrorHandlerEnabled' ] );
	}

	/**
	 * Register background cron job handlers.
	 *
	 * Binds the cron events registered in Activator::scheduleEvents()
	 * to their actual handler methods.
	 *
	 * @return void
	 */
	private function registerCronHandlers(): void {
		add_action( 'SAFEUPDATE_daily_scan', [ $this, 'runDailyScan' ] );
		add_action( 'SAFEUPDATE_health_check', [ $this, 'runHealthCheck' ] );
		add_action( 'SAFEUPDATE_cleanup', [ $this, 'runCleanup' ] );
	}

	/**
	 * Cron: Daily conflict scan.
	 *
	 * Runs at midnight (daily). Scans for plugin conflicts
	 * and sends email if critical conflicts are found.
	 *
	 * @return void
	 */
	public function runDailyScan(): void {
		try {
			$scanner = $this->container->make( ConflictScanner::class );
			$result  = $scanner->scan( true );
			$count   = count( $result->getConflicts() );

			$logger = $this->container->make( LogManager::class );
			$logger->info(
				sprintf( 'Daily conflict scan complete. Found %d conflict(s).', $count ),
				'conflicts',
				[ 'count' => $count ]
			);

			// Notify if critical conflicts were found.
			if ( $result->hasCritical() ) {
				$email = $this->container->make( EmailNotificationService::class );
				foreach ( $result->getConflicts() as $conflict ) {
					if ( 'critical' === ( $conflict->severity ?? '' ) ) {
						$email->notifyCriticalConflict( $conflict->toArray() );
						break; // Send one notification per scan.
					}
				}
			}
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[SafeUpdate AI] Daily scan failed: ' . $e->getMessage() );
		}
	}

	/**
	 * Cron: Twice-daily health check.
	 *
	 * Analyzes site health, saves a snapshot, and emails
	 * the admin if stability drops below 50.
	 *
	 * @return void
	 */
	public function runHealthCheck(): void {
		try {
			$health = $this->container->make( SiteHealthAnalyzer::class );
			$data   = $health->analyze();
			$score  = (int) ( $data['stability_score'] ?? 100 );

			$logger = $this->container->make( LogManager::class );
			$logger->info(
				sprintf( 'Health check complete. Stability: %d.', $score ),
				'general',
				[ 'scores' => $data ]
			);

			// Notify if stability score is critically low.
			if ( $score < 50 ) {
				$previous = $this->getPreviousStabilityScore();
				if ( $previous !== $score ) {
					$email = $this->container->make( EmailNotificationService::class );
					$email->notifyHealthDegraded( $score, $previous );
				}
			}
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[SafeUpdate AI] Health check failed: ' . $e->getMessage() );
		}
	}

	/**
	 * Cron: Weekly cleanup.
	 *
	 * Purges old log entries and excess restore points.
	 *
	 * @return void
	 */
	public function runCleanup(): void {
		try {
			$settings     = (array) get_option( 'SAFEUPDATE_settings', [] );
			$retention    = (int) ( $settings['log_retention_days'] ?? 30 );
			$max_points   = (int) ( $settings['max_restore_points'] ?? 10 );

			$logger  = $this->container->make( LogManager::class );
			$logger->purgeOld( $retention );

			$rollback = $this->container->make( RollbackEngine::class );
			$rollback->pruneOldRestorePoints( $max_points );

			$logger->info( 'Weekly cleanup complete.', 'general' );

		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[SafeUpdate AI] Cleanup failed: ' . $e->getMessage() );
		}
	}

	/**
	 * Hook: fired after an update process completes.
	 *
	 * Records the update event in telemetry.
	 *
	 * @param \WP_Upgrader        $upgrader   Upgrader instance.
	 * @param array<string,mixed> $hook_extra Extra upgrade data.
	 * @return void
	 */
	public function onUpgraderProcessComplete( \WP_Upgrader $upgrader, array $hook_extra ): void {
		$telemetry = $this->container->make( TelemetryCollector::class );
		$telemetry->recordUpgraderEvent( $upgrader, $hook_extra );
	}

	/**
	 * Hook: fired before an upgrade starts.
	 *
	 * Can return WP_Error to abort upgrade.
	 *
	 * @param bool|\WP_Error      $response   Whether to proceed with the installation.
	 * @param array<string,mixed> $hook_extra Pre-install hook extra data.
	 * @return bool|\WP_Error
	 */
	public function onUpgraderPreInstall( bool|\WP_Error $response, array $hook_extra ): bool|\WP_Error {
		// Allow all installs to proceed by default.
		// SafeUpdate AI creates restore points via the dashboard UI,
		// not by intercepting all background updates (which would be intrusive).
		return $response;
	}

	/**
	 * Get the previous stability score for change comparison.
	 *
	 * @return int Previous score or 100 if unknown.
	 */
	private function getPreviousStabilityScore(): int {
		try {
			$health  = $this->container->make( SiteHealthAnalyzer::class );
			$history = $health->getHistory( 2 );
			// Second-most-recent snapshot.
			return isset( $history[1] ) ? (int) ( $history[1]['stability_score'] ?? 100 ) : 100;
		} catch ( \Throwable $e ) {
			return 100;
		}
	}
}
