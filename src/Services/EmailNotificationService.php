<?php
/**
 * Email Notification Service â€” sends alert emails on failures and recovery events.
 *
 * All notifications are:
 * - Opt-in (disabled by default, configured in Settings)
 * - Rate-limited (max one per event type per hour)
 * - Non-blocking (failures silently logged, not thrown)
 * - Plain text + simple HTML (no external templates)
 *
 * @package SafeUpdateAI\Services
 */

declare(strict_types=1);

namespace SafeUpdateAI\Services;

use SafeUpdateAI\Logs\LogManager;

/**
 * Sends email alerts for critical SafeUpdate AI events.
 *
 * Triggered by:
 * - UpdateOrchestrator: failed updates
 * - SafeModeManager: safe mode entry
 * - ConflictScanner: critical conflicts (via cron)
 * - SiteHealthAnalyzer: degraded stability score (via cron)
 */
class EmailNotificationService {

	/**
	 * Settings key for email notifications.
	 *
	 * @var string
	 */
	private const SETTINGS_KEY = 'SAFEUPDATE_settings';

	/**
	 * Log manager instance.
	 *
	 * @var LogManager
	 */
	private LogManager $logger;

	/**
	 * Constructor.
	 *
	 * @param LogManager $logger Log manager.
	 */
	public function __construct( LogManager $logger ) {
		$this->logger = $logger;
	}

	/**
	 * Notify that a plugin update failed.
	 *
	 * @param string $plugin_slug  Plugin file path.
	 * @param string $error_message Error description.
	 * @param bool   $rolled_back  Whether an automatic rollback was triggered.
	 * @return bool True if email was sent, false if disabled/failed.
	 */
	public function notifyUpdateFailed( string $plugin_slug, string $error_message, bool $rolled_back = false ): bool {
		if ( ! $this->isEnabled() ) {
			return false;
		}

		$rate_key = 'SAFEUPDATE_email_update_failed_' . md5( $plugin_slug );
		if ( ! $this->checkRateLimit( $rate_key ) ) {
			return false;
		}

		$site_name = get_bloginfo( 'name' );
		$site_url  = get_site_url();
		$plugin    = basename( dirname( $plugin_slug ) ) ?: $plugin_slug;

		$subject = sprintf(
			/* translators: 1: plugin name, 2: site name */
			__( '[%1$s] Plugin Update Failed: %2$s', 'safeupdate' ),
			$site_name,
			$plugin
		);

		$body  = sprintf( __( 'Hello,', 'safeupdate' ) ) . "\n\n";
		$body .= sprintf(
			/* translators: 1: plugin slug, 2: site name */
			__( 'A plugin update failed on your site "%1$s" (%2$s).', 'safeupdate' ),
			$site_name,
			$site_url
		) . "\n\n";
		$body .= sprintf( __( 'Plugin: %s', 'safeupdate' ), $plugin ) . "\n";
		$body .= sprintf( __( 'Error: %s', 'safeupdate' ), $error_message ) . "\n";

		if ( $rolled_back ) {
			$body .= "\n" . __( 'Good news: An automatic rollback was triggered. Your site has been restored to its previous state.', 'safeupdate' ) . "\n";
		} else {
			$body .= "\n" . __( 'Note: Automatic rollback was not configured. You may need to manually restore your site.', 'safeupdate' ) . "\n";
		}

		$body .= "\n" . sprintf( __( 'Recovery Center: %s', 'safeupdate' ), admin_url( 'admin.php?page=safeupdate-recovery' ) ) . "\n\n";
		$body .= __( 'SafeUpdate AI', 'safeupdate' );

		return $this->sendMail( $subject, $body );
	}

	/**
	 * Notify that safe mode was automatically entered due to a crash loop.
	 *
	 * @param int    $crash_count     Number of consecutive crashes detected.
	 * @param string $isolated_plugin Plugin that was isolated (empty if none).
	 * @return bool
	 */
	public function notifyCrashLoopDetected( int $crash_count, string $isolated_plugin = '' ): bool {
		if ( ! $this->isEnabled() ) {
			return false;
		}

		$rate_key = 'SAFEUPDATE_email_crash_loop';
		if ( ! $this->checkRateLimit( $rate_key ) ) {
			return false;
		}

		$site_name = get_bloginfo( 'name' );
		$site_url  = get_site_url();

		$subject = sprintf(
			/* translators: %s: site name */
			__( '[URGENT] %s â€” Crash Loop Detected â€” Safe Mode Activated', 'safeupdate' ),
			$site_name
		);

		$body  = __( 'URGENT: A crash loop has been detected on your site.', 'safeupdate' ) . "\n\n";
		$body .= sprintf( __( 'Site: %s (%s)', 'safeupdate' ), $site_name, $site_url ) . "\n";
		$body .= sprintf( __( 'Consecutive failures: %d', 'safeupdate' ), $crash_count ) . "\n";

		if ( $isolated_plugin ) {
			$body .= sprintf( __( 'Isolated plugin: %s', 'safeupdate' ), $isolated_plugin ) . "\n";
			$body .= "\n" . __( 'SafeUpdate AI has automatically entered Safe Mode and isolated the suspected plugin.', 'safeupdate' ) . "\n";
		} else {
			$body .= "\n" . __( 'SafeUpdate AI has automatically entered Safe Mode.', 'safeupdate' ) . "\n";
		}

		$body .= "\n" . sprintf( __( 'Recovery URL: %s', 'safeupdate' ), admin_url( 'admin.php?safeupdate_recovery=1' ) ) . "\n";
		$body .= sprintf( __( 'Recovery Center: %s', 'safeupdate' ), admin_url( 'admin.php?page=safeupdate-recovery' ) ) . "\n\n";
		$body .= __( 'SafeUpdate AI', 'safeupdate' );

		return $this->sendMail( $subject, $body );
	}

	/**
	 * Notify that a critical plugin conflict was detected.
	 *
	 * @param array<string,mixed> $conflict_data Conflict data array.
	 * @return bool
	 */
	public function notifyCriticalConflict( array $conflict_data ): bool {
		if ( ! $this->isEnabled() ) {
			return false;
		}

		$rate_key = 'SAFEUPDATE_email_critical_conflict';
		if ( ! $this->checkRateLimit( $rate_key ) ) {
			return false;
		}

		$site_name   = get_bloginfo( 'name' );
		$conflict_type = $conflict_data['conflict_type'] ?? 'unknown';
		$description   = $conflict_data['description'] ?? '';

		$subject = sprintf(
			/* translators: 1: site name, 2: conflict type */
			__( '[%1$s] Critical Conflict Detected: %2$s', 'safeupdate' ),
			$site_name,
			str_replace( '_', ' ', $conflict_type )
		);

		$body  = sprintf( __( 'A critical plugin conflict was detected on %s.', 'safeupdate' ), $site_name ) . "\n\n";
		$body .= sprintf( __( 'Type: %s', 'safeupdate' ), $conflict_type ) . "\n";
		$body .= sprintf( __( 'Severity: %s', 'safeupdate' ), $conflict_data['severity'] ?? 'critical' ) . "\n";

		if ( $description ) {
			$body .= sprintf( __( 'Details: %s', 'safeupdate' ), $description ) . "\n";
		}

		if ( ! empty( $conflict_data['plugin_a'] ) ) {
			$body .= sprintf( __( 'Plugin A: %s', 'safeupdate' ), $conflict_data['plugin_a'] ) . "\n";
		}

		if ( ! empty( $conflict_data['plugin_b'] ) ) {
			$body .= sprintf( __( 'Plugin B: %s', 'safeupdate' ), $conflict_data['plugin_b'] ) . "\n";
		}

		$body .= "\n" . sprintf( __( 'Conflict Center: %s', 'safeupdate' ), admin_url( 'admin.php?page=safeupdate-conflicts' ) ) . "\n\n";
		$body .= __( 'SafeUpdate AI', 'safeupdate' );

		return $this->sendMail( $subject, $body );
	}

	/**
	 * Notify that site stability score has degraded.
	 *
	 * @param int $current_score  Current stability score.
	 * @param int $previous_score Previous stability score.
	 * @return bool
	 */
	public function notifyHealthDegraded( int $current_score, int $previous_score ): bool {
		if ( ! $this->isEnabled() ) {
			return false;
		}

		$rate_key = 'SAFEUPDATE_email_health_degraded';
		if ( ! $this->checkRateLimit( $rate_key, 6 * HOUR_IN_SECONDS ) ) {
			return false;
		}

		$site_name = get_bloginfo( 'name' );
		$site_url  = get_site_url();

		$subject = sprintf(
			/* translators: 1: site name, 2: score */
			__( '[%1$s] Site Health Warning â€” Stability Score: %2$d/100', 'safeupdate' ),
			$site_name,
			$current_score
		);

		$body  = sprintf( __( 'Your site stability score has dropped on %s.', 'safeupdate' ), $site_name ) . "\n\n";
		$body .= sprintf( __( 'Site: %s', 'safeupdate' ), $site_url ) . "\n";
		$body .= sprintf( __( 'Previous score: %d/100', 'safeupdate' ), $previous_score ) . "\n";
		$body .= sprintf( __( 'Current score:  %d/100', 'safeupdate' ), $current_score ) . "\n";
		$body .= "\n" . __( 'A low stability score can indicate failed updates, unresolved conflicts, or missing restore points.', 'safeupdate' ) . "\n";
		$body .= "\n" . sprintf( __( 'View Health Report: %s', 'safeupdate' ), admin_url( 'admin.php?page=safeupdate-health' ) ) . "\n\n";
		$body .= __( 'SafeUpdate AI', 'safeupdate' );

		return $this->sendMail( $subject, $body );
	}

	/**
	 * Internal mail sender.
	 *
	 * All plugin email is routed through this method.
	 * Uses wp_mail() â€” respects any installed SMTP plugin.
	 *
	 * @param string $subject Email subject.
	 * @param string $body    Plain text email body.
	 * @return bool Whether the email was accepted for sending.
	 */
	public function sendMail( string $subject, string $body ): bool {
		try {
			$to      = $this->getNotificationEmail();
			$headers = [ 'Content-Type: text/plain; charset=UTF-8' ];

			$sent = wp_mail( $to, $subject, $body, $headers );

			if ( $sent ) {
				$this->logger->info(
					sprintf( 'Email notification sent: %s', $subject ),
					'general',
					[ 'to' => $to ]
				);
			} else {
				$this->logger->warning(
					sprintf( 'Email notification failed: %s', $subject ),
					'general',
					[ 'to' => $to ]
				);
			}

			return $sent;

		} catch ( \Throwable $e ) {
			$this->logger->error(
				'Email send exception: ' . $e->getMessage(),
				'general'
			);
			return false;
		}
	}

	/**
	 * Check if email notifications are enabled.
	 *
	 * @return bool
	 */
	private function isEnabled(): bool {
		$settings = (array) get_option( self::SETTINGS_KEY, [] );
		return ! empty( $settings['email_notifications'] );
	}

	/**
	 * Get the configured notification email address.
	 *
	 * @return string Email address.
	 */
	private function getNotificationEmail(): string {
		$settings = (array) get_option( self::SETTINGS_KEY, [] );
		$email    = $settings['notification_email'] ?? '';

		if ( empty( $email ) || ! is_email( $email ) ) {
			$email = (string) get_option( 'admin_email', '' );
		}

		return $email;
	}

	/**
	 * Check and update a rate limit transient.
	 *
	 * @param string $key     Transient key.
	 * @param int    $window  Time window in seconds (default: 1 hour).
	 * @return bool True if action is within rate limit, false if throttled.
	 */
	private function checkRateLimit( string $key, int $window = HOUR_IN_SECONDS ): bool {
		try {
			if ( get_transient( $key ) ) {
				return false;
			}

			set_transient( $key, true, $window );
			return true;

		} catch ( \Throwable $e ) {
			return true; // Allow if rate limit check fails.
		}
	}
}
