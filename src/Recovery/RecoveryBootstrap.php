<?php
/**
 * Recovery Bootstrap â€” Layer 1 pre-admin recovery system.
 *
 * This is the ultra-lightweight recovery layer that loads BEFORE
 * the main plugin application. It detects crash loops and enters
 * safe mode without depending on the full plugin stack.
 *
 * LOAD ORDER:
 * 1. safeupdate.php includes this file directly (require_once)
 * 2. RecoveryBootstrap::initialize() is called immediately
 * 3. If crash loop: enter safe mode, isolate offending plugin
 * 4. Normal plugin boot continues regardless
 *
 * DESIGN CONSTRAINTS:
 * - Must NOT throw exceptions (all try/catch)
 * - Must NOT depend on Composer autoloader
 * - Must NOT require custom DB tables
 * - Must work with partial WordPress initialization
 * - Must not block normal plugin operation
 *
 * @package SafeUpdateAI\Recovery
 */

declare(strict_types=1);

namespace SafeUpdateAI\Recovery;

/**
 * Recovery Bootstrap Layer.
 *
 * Acts as a circuit breaker â€” if the site is crashing repeatedly,
 * it automatically isolates the suspected plugin and enters safe mode.
 *
 * Architecture: Two-layer plugin design.
 * - Layer 1 (this file): Ultra-lightweight, recovery-first, boots early
 * - Layer 2 (Plugin.php): Full application, can fail without breaking recovery
 */
class RecoveryBootstrap {

	/**
	 * Option key indicating recovery bootstrap has been initialized.
	 *
	 * @var string
	 */
	private const INITIALIZED_KEY = 'SAFEUPDATE_bootstrap_initialized';

	/**
	 * Initialize the recovery bootstrap layer.
	 *
	 * Called from the main plugin file before any other initialization.
	 * Registers early hooks and starts crash detection.
	 *
	 * @return void
	 */
	public static function initialize(): void {
		try {
			// Require dependent classes inline (no autoloader dependency).
			self::requireDependencies();

			// Register early hooks at the lowest possible WordPress hook.
			add_action( 'muplugins_loaded', [ self::class, 'onEarlyBoot' ], 1 );
			add_action( 'plugins_loaded', [ self::class, 'onPluginsLoaded' ], 1 );

			// Register recovery endpoint handler early.
			add_action( 'admin_init', [ self::class, 'handleRecoveryRequest' ], 1 );
			add_action( 'admin_init', [ self::class, 'onSuccessfulAdminLoad' ], 999 );

		} catch ( \Throwable $e ) {
			// Silently fail â€” never break WordPress boot.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[SafeUpdate AI] RecoveryBootstrap initialization failed: ' . $e->getMessage() );
		}
	}

	/**
	 * Early boot handler â€” runs on muplugins_loaded (very early).
	 *
	 * Increments crash counter. If crash loop detected, enters safe mode.
	 * This fires before all normal plugins have loaded.
	 *
	 * @return void
	 */
	public static function onEarlyBoot(): void {
		try {
			// Only track admin requests â€” not frontend page loads.
			if ( ! self::isAdminRequest() ) {
				return;
			}

			// Skip recovery page itself to prevent infinite loops.
			if ( self::isRecoveryRequest() ) {
				return;
			}

			// Skip AJAX, cron, and REST requests.
			if ( wp_doing_ajax() || wp_doing_cron() ) {
				return;
			}

			// If already in safe mode, don't re-enter.
			if ( SafeModeManager::isInSafeMode() ) {
				return;
			}

			// Increment crash counter.
			$crash_count = CrashDetector::incrementCrashCount();

			// If crash loop threshold reached, automatically enter safe mode.
			if ( CrashDetector::isCrashLoopDetected() ) {
				self::triggerAutoRecovery( $crash_count );
			}

		} catch ( \Throwable $e ) {
			// Silently absorb all exceptions â€” must not break WordPress.
		}
	}

	/**
	 * Plugins-loaded handler â€” secondary check after all plugins load.
	 *
	 * @return void
	 */
	public static function onPluginsLoaded(): void {
		try {
			// Check if safe mode was just entered and display admin notice.
			if ( SafeModeManager::isInSafeMode() && is_admin() ) {
				add_action( 'admin_notices', [ self::class, 'showSafeModeNotice' ] );
			}
		} catch ( \Throwable $e ) {
			// Silently fail.
		}
	}

	/**
	 * Reset crash counter on successful admin page load.
	 *
	 * Fires at admin_init priority 999 â€” after all plugins have loaded
	 * and executed their admin_init hooks without fatal errors.
	 *
	 * @return void
	 */
	public static function onSuccessfulAdminLoad(): void {
		try {
			// If we reached admin_init at priority 999 without a fatal,
			// the admin load was successful â€” reset the crash counter.
			if ( ! self::isRecoveryRequest() && ! wp_doing_ajax() ) {
				CrashDetector::resetCrashCount();
			}
		} catch ( \Throwable $e ) {
			// Silently fail.
		}
	}

	/**
	 * Handle recovery endpoint requests.
	 *
	 * Intercepts ?safeupdate_recovery=1 requests early in admin_init.
	 * This allows recovery actions to be taken before full page render.
	 *
	 * @return void
	 */
	public static function handleRecoveryRequest(): void {
		if ( ! self::isRecoveryRequest() ) {
			return;
		}

		try {
			// Security: require manage_options capability.
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die(
					esc_html__( 'You do not have sufficient permissions to access recovery mode.', 'safeupdate' ),
					esc_html__( 'Permission Denied', 'safeupdate' ),
					[ 'response' => 403 ]
				);
			}

			$action = isset( $_GET['safeupdate_action'] ) // phpcs:ignore WordPress.Security.NonceVerification
				? sanitize_key( $_GET['safeupdate_action'] ) // phpcs:ignore WordPress.Security.NonceVerification
				: '';

			// Actions that modify state require nonce verification.
			$modifying_actions = [ 'enter_safe_mode', 'exit_safe_mode', 'disable_last_plugin', 'rollback_latest', 'reset_crash_counter' ];

			if ( in_array( $action, $modifying_actions, true ) ) {
				$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
				if ( ! wp_verify_nonce( $nonce, 'safeupdate_recovery' ) ) {
					wp_die(
						esc_html__( 'Security check failed. Please try again.', 'safeupdate' ),
						esc_html__( 'Security Error', 'safeupdate' ),
						[ 'response' => 403 ]
					);
				}

				// Rate limit: max 10 recovery actions per hour.
				if ( ! self::checkRateLimit() ) {
					wp_die(
						esc_html__( 'Recovery action rate limit exceeded. Please wait before trying again.', 'safeupdate' ),
						esc_html__( 'Rate Limited', 'safeupdate' ),
						[ 'response' => 429 ]
					);
				}

				self::executeRecoveryAction( $action );
			}

			// If this is a recovery page view request, render the dedicated page.
			// The RecoveryEndpoint class handles the full page rendering.
			if ( class_exists( '\SafeUpdateAI\Recovery\RecoveryEndpoint' ) ) {
				\SafeUpdateAI\Recovery\RecoveryEndpoint::render();
				exit;
			}

		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[SafeUpdate AI] Recovery handler error: ' . $e->getMessage() );
		}
	}

	/**
	 * Display a persistent safe mode notice in the admin.
	 *
	 * @return void
	 */
	public static function showSafeModeNotice(): void {
		$info = SafeModeManager::getSafeModeInfo();
		?>
		<div class="notice notice-error">
			<p>
				<strong><?php esc_html_e( 'SafeUpdate AI â€” Safe Mode Active', 'safeupdate' ); ?></strong>
				<?php if ( $info['isolated_plugin'] ) : ?>
					<?php
					printf(
						/* translators: %s: plugin slug */
						esc_html__( ' Plugin "%s" has been temporarily deactivated.', 'safeupdate' ),
						esc_html( $info['isolated_plugin'] )
					);
					?>
				<?php endif; ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=safeupdate-recovery' ) ); ?>">
					<?php esc_html_e( 'View Recovery Center â†’', 'safeupdate' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Automatically trigger recovery mode after crash loop detected.
	 *
	 * @param int $crash_count Current crash count.
	 * @return void
	 */
	private static function triggerAutoRecovery( int $crash_count ): void {
		$reason = sprintf(
			'Automatic recovery: %d consecutive admin load failures detected.',
			$crash_count
		);

		SafeModeManager::enterSafeMode( $reason, true );

		// Reset crash counter to prevent repeated triggering.
		CrashDetector::resetCrashCount();
	}

	/**
	 * Execute a recovery action.
	 *
	 * @param string $action Recovery action slug.
	 * @return void
	 */
	private static function executeRecoveryAction( string $action ): void {
		switch ( $action ) {
			case 'enter_safe_mode':
				SafeModeManager::enterSafeMode( 'Manual activation via recovery page', true );
				self::redirectToRecoveryPage( 'safe_mode_entered' );
				break;

			case 'exit_safe_mode':
				SafeModeManager::exitSafeMode();
				wp_safe_redirect( admin_url( 'admin.php?page=safeupdate-recovery&su_notice=safe_mode_exited' ) );
				exit;

			case 'disable_last_plugin':
				$plugin = PluginIsolator::getLastChangedPlugin();
				if ( $plugin ) {
					PluginIsolator::isolatePlugin( $plugin );
				}
				self::redirectToRecoveryPage( 'plugin_isolated' );
				break;

			case 'reset_crash_counter':
				CrashDetector::resetCrashCount();
				self::redirectToRecoveryPage( 'crash_counter_reset' );
				break;

			case 'rollback_latest':
				// Delegate to rollback engine if available.
				self::performLatestRollback();
				break;
		}
	}

	/**
	 * Perform rollback of the latest update if rollback engine is available.
	 *
	 * @return void
	 */
	private static function performLatestRollback(): void {
		try {
			if ( ! class_exists( '\SafeUpdateAI\Core\Plugin' )
				 || ! method_exists( '\SafeUpdateAI\Core\Plugin', 'getContainer' ) ) {
				self::redirectToRecoveryPage( 'rollback_unavailable' );
				return;
			}

			$container = \SafeUpdateAI\Core\Plugin::getContainer();
			if ( ! $container ) {
				self::redirectToRecoveryPage( 'rollback_unavailable' );
				return;
			}

			$db = $container->make( \SafeUpdateAI\Database\DatabaseManager::class );

			// Find the most recent pre-update restore point.
			$points = $db->getRows(
				'SAFEUPDATE_restore_points',
				[ 'type' => 'pre_update', 'status' => 'active' ],
				'created_at',
				'DESC',
				1
			);

			if ( empty( $points ) ) {
				self::redirectToRecoveryPage( 'no_restore_point' );
				return;
			}

			$engine = $container->make( \SafeUpdateAI\Rollback\RollbackEngine::class );
			$result = $engine->rollback( (int) $points[0]['id'], false );

			if ( $result->isSuccess() ) {
				self::redirectToRecoveryPage( 'rollback_success' );
			} else {
				self::redirectToRecoveryPage( 'rollback_failed' );
			}

		} catch ( \Throwable $e ) {
			self::redirectToRecoveryPage( 'rollback_error' );
		}
	}

	/**
	 * Redirect back to the recovery page with a status parameter.
	 *
	 * @param string $status Status slug for success/failure messaging.
	 * @return void
	 */
	private static function redirectToRecoveryPage( string $status ): void {
		wp_safe_redirect(
			add_query_arg(
				[
					'safeupdate_recovery' => '1',
					'su_status'           => sanitize_key( $status ),
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Rate limit recovery actions to prevent abuse.
	 *
	 * Allows max 10 recovery actions per hour.
	 *
	 * @return bool True if action is allowed, false if rate limited.
	 */
	private static function checkRateLimit(): bool {
		try {
			$key   = 'SAFEUPDATE_recovery_rate';
			$count = (int) get_transient( $key );

			if ( $count >= 10 ) {
				return false;
			}

			set_transient( $key, $count + 1, HOUR_IN_SECONDS );
			return true;

		} catch ( \Throwable $e ) {
			return true; // Allow if rate limit check fails.
		}
	}

	/**
	 * Check if the current request is a recovery page request.
	 *
	 * @return bool
	 */
	private static function isRecoveryRequest(): bool {
		return isset( $_GET['safeupdate_recovery'] ) // phpcs:ignore WordPress.Security.NonceVerification
			&& '1' === sanitize_text_field( $_GET['safeupdate_recovery'] ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	/**
	 * Check if the current request is an admin request.
	 *
	 * @return bool
	 */
	private static function isAdminRequest(): bool {
		return defined( 'WP_ADMIN' ) && WP_ADMIN;
	}

	/**
	 * Require dependency files without the autoloader.
	 *
	 * Ensures CrashDetector, PluginIsolator, SafeModeManager are available
	 * in pre-boot context where the Composer autoloader may not be loaded yet.
	 *
	 * @return void
	 */
	private static function requireDependencies(): void {
		$dir = __DIR__;
		$files = [
			$dir . '/CrashDetector.php',
			$dir . '/PluginIsolator.php',
			$dir . '/SafeModeManager.php',
			$dir . '/RecoveryEndpoint.php',
		];

		foreach ( $files as $file ) {
			if ( file_exists( $file ) && ! class_exists( '\\SafeUpdateAI\\Recovery\\' . basename( $file, '.php' ) ) ) {
				require_once $file;
			}
		}
	}
}
