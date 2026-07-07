<?php
/**
 * Recovery Endpoint â€” emergency recovery page renderer.
 *
 * Accessed via: /wp-admin/?safeupdate_recovery=1
 *
 * Renders a minimal, self-contained recovery page that works
 * even when the normal WordPress admin is broken or inaccessible.
 * Does NOT depend on wp-admin page framework, React, or REST API.
 *
 * Security:
 * - Requires manage_options capability
 * - Nonce-protected for all modifying actions
 * - Rate-limited (max 10 actions/hour)
 * - No public access
 *
 * @package SafeUpdateAI\Recovery
 */

declare(strict_types=1);

namespace SafeUpdateAI\Recovery;

/**
 * Emergency recovery endpoint.
 *
 * Outputs a standalone HTML page for recovery operations.
 * Intentionally minimal â€” no plugins, no themes, no React.
 */
class RecoveryEndpoint {

	/**
	 * Render the emergency recovery page.
	 *
	 * Called by RecoveryBootstrap::handleRecoveryRequest().
	 * Bypasses the normal WordPress admin rendering pipeline.
	 *
	 * @return void
	 */
	public static function render(): void {
		// Set response headers.
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/html; charset=UTF-8' );
			header( 'X-Frame-Options: SAMEORIGIN' );
			header( 'X-Content-Type-Options: nosniff' );
		}

		$status       = isset( $_GET['su_status'] ) ? sanitize_key( $_GET['su_status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$action_msg   = self::getStatusMessage( $status );
		$safe_info    = SafeModeManager::getSafeModeInfo();
		$crash_count  = CrashDetector::getCrashCount();
		$last_update  = PluginIsolator::getLastChangedPlugin();
		$isolated     = PluginIsolator::getIsolatedPlugin();
		$recovery_steps = SafeModeManager::getSuggestedRecoverySteps();
		$site_name    = get_bloginfo( 'name' );
		$admin_url    = admin_url( 'admin.php' );

		// Build action URLs with nonces.
		$actions = [
			'enter_safe_mode'    => wp_nonce_url( add_query_arg( [ 'safeupdate_recovery' => '1', 'safeupdate_action' => 'enter_safe_mode' ], $admin_url ), 'safeupdate_recovery' ),
			'exit_safe_mode'     => wp_nonce_url( add_query_arg( [ 'safeupdate_recovery' => '1', 'safeupdate_action' => 'exit_safe_mode' ], $admin_url ), 'safeupdate_recovery' ),
			'disable_last'       => wp_nonce_url( add_query_arg( [ 'safeupdate_recovery' => '1', 'safeupdate_action' => 'disable_last_plugin' ], $admin_url ), 'safeupdate_recovery' ),
			'rollback_latest'    => wp_nonce_url( add_query_arg( [ 'safeupdate_recovery' => '1', 'safeupdate_action' => 'rollback_latest' ], $admin_url ), 'safeupdate_recovery' ),
			'reset_crash'        => wp_nonce_url( add_query_arg( [ 'safeupdate_recovery' => '1', 'safeupdate_action' => 'reset_crash_counter' ], $admin_url ), 'safeupdate_recovery' ),
			'diagnostics'        => add_query_arg( [ 'safeupdate_recovery' => '1', 'safeupdate_action' => 'show_diagnostics' ], $admin_url ),
			'dashboard'          => admin_url( 'admin.php?page=safeupdate' ),
			'wp_plugins'         => admin_url( 'plugins.php' ),
		];

		// Get recent logs if available.
		$recent_logs = self::getRecentLogs();

		self::outputPage(
			$site_name,
			$action_msg,
			$safe_info,
			$crash_count,
			$last_update,
			$isolated,
			$recovery_steps,
			$actions,
			$recent_logs
		);
	}

	/**
	 * Output the emergency recovery HTML page.
	 *
	 * Intentionally uses minimal inline CSS â€” no external dependencies.
	 * This page must render even if WordPress admin CSS is broken.
	 *
	 * @param string               $site_name       Site name.
	 * @param array{type:string,message:string}|null $action_msg Status message from completed action.
	 * @param array<string,mixed>  $safe_info       Safe mode info.
	 * @param int                  $crash_count     Current crash count.
	 * @param string               $last_update     Last updated plugin.
	 * @param string               $isolated        Currently isolated plugin.
	 * @param array<string>        $recovery_steps  Suggested recovery steps.
	 * @param array<string,string> $actions         Action URLs.
	 * @param array<array>         $recent_logs     Recent log entries.
	 * @return void
	 */
	private static function outputPage(
		string $site_name,
		?array $action_msg,
		array  $safe_info,
		int    $crash_count,
		string $last_update,
		string $isolated,
		array  $recovery_steps,
		array  $actions,
		array  $recent_logs
	): void {
		$safe_mode = $safe_info['active'];
		?><!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html__( 'SafeUpdate AI â€” Emergency Recovery', 'safeupdate' ); ?></title>
	<style>
		*,*::before,*::after{box-sizing:border-box}
		body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#1a1a2e;color:#e2e8f0;margin:0;padding:20px;font-size:14px;line-height:1.6}
		.container{max-width:800px;margin:0 auto}
		.header{background:linear-gradient(135deg,#16213e 0%,#0f3460 100%);border-radius:12px;padding:24px;margin-bottom:20px;border:1px solid #e53e3e}
		.header h1{margin:0 0 4px;font-size:22px;color:#fed7d7;display:flex;align-items:center;gap:10px}
		.header .subtitle{color:#a0aec0;font-size:13px;margin:0}
		.badge{display:inline-flex;align-items:center;gap:4px;padding:2px 10px;border-radius:100px;font-size:12px;font-weight:700}
		.badge-danger{background:#742a2a;color:#fed7d7;border:1px solid #e53e3e}
		.badge-warning{background:#744210;color:#fefcbf;border:1px solid #d69e2e}
		.badge-success{background:#22543d;color:#c6f6d5;border:1px solid #38a169}
		.badge-info{background:#1a365d;color:#bee3f8;border:1px solid #3182ce}
		.card{background:#16213e;border-radius:10px;border:1px solid #2d3748;margin-bottom:16px;overflow:hidden}
		.card-header{padding:14px 20px;background:#0f3460;border-bottom:1px solid #2d3748;font-weight:700;font-size:13px;color:#a0aec0;text-transform:uppercase;letter-spacing:.05em;display:flex;align-items:center;gap:8px}
		.card-body{padding:20px}
		.alert{padding:14px 20px;border-radius:8px;margin-bottom:16px;border-left:4px solid;font-size:14px}
		.alert-success{background:#22543d;border-color:#38a169;color:#c6f6d5}
		.alert-error{background:#742a2a;border-color:#e53e3e;color:#fed7d7}
		.alert-warning{background:#744210;border-color:#d69e2e;color:#fefcbf}
		.actions-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}
		.action-btn{display:block;padding:14px;border-radius:8px;text-decoration:none;font-weight:600;font-size:13px;text-align:center;transition:.15s;border:2px solid transparent;cursor:pointer}
		.btn-primary{background:#2b6cb0;color:#fff;border-color:#2b6cb0}
		.btn-primary:hover{background:#2c5282;color:#fff}
		.btn-danger{background:#c53030;color:#fff;border-color:#c53030}
		.btn-danger:hover{background:#9b2c2c;color:#fff}
		.btn-success{background:#276749;color:#fff;border-color:#276749}
		.btn-success:hover{background:#22543d;color:#fff}
		.btn-ghost{background:transparent;color:#a0aec0;border-color:#4a5568}
		.btn-ghost:hover{background:#2d3748;color:#e2e8f0}
		.stat-row{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:16px}
		.stat{background:#0f3460;border-radius:8px;padding:14px;text-align:center}
		.stat-value{font-size:28px;font-weight:800;line-height:1;margin-bottom:4px}
		.stat-label{font-size:11px;color:#a0aec0;text-transform:uppercase;letter-spacing:.04em}
		.steps-list{list-style:none;margin:0;padding:0}
		.steps-list li{padding:8px 0;border-bottom:1px solid #2d3748;display:flex;gap:10px;font-size:13px}
		.steps-list li::before{content:"â†’";color:#4299e1;flex-shrink:0}
		.log-list{font-family:monospace;font-size:12px;max-height:200px;overflow-y:auto}
		.log-row{display:grid;grid-template-columns:120px 60px 1fr;gap:8px;padding:4px 0;border-bottom:1px solid #2d3748}
		.log-time{color:#718096}
		.log-error{color:#fc8181}
		.log-warning{color:#f6e05e}
		.log-info{color:#63b3ed}
		code{background:#0f3460;padding:2px 6px;border-radius:4px;font-size:12px;color:#90cdf4}
		.home-link{margin-top:20px;text-align:center}
		.home-link a{color:#63b3ed;text-decoration:none;font-size:13px}
	</style>
</head>
<body>
	<div class="container">

		<!-- Header -->
		<div class="header">
			<h1>
				ðŸ›¡ <?php esc_html_e( 'SafeUpdate AI â€” Emergency Recovery', 'safeupdate' ); ?>
			</h1>
			<p class="subtitle">
				<?php echo esc_html( $site_name ); ?>
				<?php if ( $safe_mode ) : ?>
					&nbsp;&nbsp;<span class="badge badge-danger"><?php esc_html_e( 'SAFE MODE ACTIVE', 'safeupdate' ); ?></span>
				<?php else : ?>
					&nbsp;&nbsp;<span class="badge badge-success"><?php esc_html_e( 'NORMAL', 'safeupdate' ); ?></span>
				<?php endif; ?>
			</p>
		</div>

		<!-- Action Status Message -->
		<?php if ( $action_msg ) : ?>
			<div class="alert alert-<?php echo esc_attr( $action_msg['type'] ); ?>">
				<?php echo esc_html( $action_msg['message'] ); ?>
			</div>
		<?php endif; ?>

		<!-- Stats -->
		<div class="stat-row">
			<div class="stat">
				<div class="stat-value" style="color:<?php echo $crash_count >= 3 ? '#fc8181' : ( $crash_count > 0 ? '#f6e05e' : '#68d391' ); ?>">
					<?php echo (int) $crash_count; ?>
				</div>
				<div class="stat-label"><?php esc_html_e( 'Crash Count', 'safeupdate' ); ?></div>
			</div>
			<div class="stat">
				<div class="stat-value" style="color:<?php echo $safe_mode ? '#fc8181' : '#68d391'; ?>">
					<?php echo $safe_mode ? esc_html__( 'ON', 'safeupdate' ) : esc_html__( 'OFF', 'safeupdate' ); ?>
				</div>
				<div class="stat-label"><?php esc_html_e( 'Safe Mode', 'safeupdate' ); ?></div>
			</div>
			<div class="stat">
				<div class="stat-value" style="font-size:14px; color:#90cdf4;">
					<?php echo $isolated ? esc_html( substr( basename( $isolated, '.php' ), 0, 12 ) ) : 'â€”'; ?>
				</div>
				<div class="stat-label"><?php esc_html_e( 'Isolated', 'safeupdate' ); ?></div>
			</div>
		</div>

		<!-- Recovery Actions -->
		<div class="card">
			<div class="card-header">âš¡ <?php esc_html_e( 'Recovery Actions', 'safeupdate' ); ?></div>
			<div class="card-body">
				<div class="actions-grid">
					<?php if ( $safe_mode ) : ?>
						<a href="<?php echo esc_url( $actions['exit_safe_mode'] ); ?>" class="action-btn btn-success">
							âœ“ <?php esc_html_e( 'Exit Safe Mode', 'safeupdate' ); ?>
						</a>
					<?php else : ?>
						<a href="<?php echo esc_url( $actions['enter_safe_mode'] ); ?>" class="action-btn btn-danger"
						   onclick="return confirm('<?php esc_attr_e( 'Enter safe mode? The last updated plugin will be temporarily deactivated.', 'safeupdate' ); ?>')">
							ðŸ›¡ <?php esc_html_e( 'Enter Safe Mode', 'safeupdate' ); ?>
						</a>
					<?php endif; ?>

					<?php if ( $last_update ) : ?>
						<a href="<?php echo esc_url( $actions['disable_last'] ); ?>" class="action-btn btn-danger"
						   onclick="return confirm('<?php esc_attr_e( 'Isolate the last updated plugin?', 'safeupdate' ); ?>')">
							ðŸ”Œ <?php esc_html_e( 'Isolate Last Plugin', 'safeupdate' ); ?>
						</a>
					<?php else : ?>
						<span class="action-btn btn-ghost" style="opacity:.5; cursor:not-allowed;">
							ðŸ”Œ <?php esc_html_e( 'No Recent Update Tracked', 'safeupdate' ); ?>
						</span>
					<?php endif; ?>

					<a href="<?php echo esc_url( $actions['rollback_latest'] ); ?>" class="action-btn btn-primary"
					   onclick="return confirm('<?php esc_attr_e( 'Roll back to the latest restore point?', 'safeupdate' ); ?>')">
						â†© <?php esc_html_e( 'Rollback Latest Update', 'safeupdate' ); ?>
					</a>

					<a href="<?php echo esc_url( $actions['reset_crash'] ); ?>" class="action-btn btn-ghost">
						â†º <?php esc_html_e( 'Reset Crash Counter', 'safeupdate' ); ?>
					</a>
				</div>
			</div>
		</div>

		<!-- Site State -->
		<div class="card">
			<div class="card-header">ðŸ“‹ <?php esc_html_e( 'Site State', 'safeupdate' ); ?></div>
			<div class="card-body">
				<table style="width:100%;border-collapse:collapse;font-size:13px;">
					<?php
					$state_items = [
						__( 'Last Updated Plugin', 'safeupdate' ) => $last_update ?: __( 'None tracked', 'safeupdate' ),
						__( 'Currently Isolated', 'safeupdate' )  => $isolated ?: __( 'None', 'safeupdate' ),
						__( 'Safe Mode Since', 'safeupdate' )      => $safe_info['entered_at'] ?: 'â€”',
						__( 'Safe Mode Reason', 'safeupdate' )     => $safe_info['reason'] ?: 'â€”',
						__( 'WordPress Version', 'safeupdate' )    => get_bloginfo( 'version' ),
						__( 'PHP Version', 'safeupdate' )          => PHP_VERSION,
					];
					foreach ( $state_items as $label => $value ) : ?>
						<tr style="border-bottom:1px solid #2d3748;">
							<td style="padding:8px 0;color:#a0aec0;width:40%"><?php echo esc_html( $label ); ?></td>
							<td style="padding:8px 0;"><code><?php echo esc_html( $value ); ?></code></td>
						</tr>
					<?php endforeach; ?>
				</table>
			</div>
		</div>

		<!-- Recovery Steps -->
		<?php if ( ! empty( $recovery_steps ) ) : ?>
		<div class="card">
			<div class="card-header">ðŸ”§ <?php esc_html_e( 'Suggested Recovery Steps', 'safeupdate' ); ?></div>
			<div class="card-body">
				<ul class="steps-list">
					<?php foreach ( $recovery_steps as $step ) : ?>
						<li><?php echo esc_html( $step ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<?php endif; ?>

		<!-- Recent Logs -->
		<?php if ( ! empty( $recent_logs ) ) : ?>
		<div class="card">
			<div class="card-header">ðŸ“œ <?php esc_html_e( 'Recent Log Entries', 'safeupdate' ); ?></div>
			<div class="card-body">
				<div class="log-list">
					<?php foreach ( $recent_logs as $log ) : ?>
						<div class="log-row">
							<span class="log-time"><?php echo esc_html( date_i18n( 'M j g:i:sa', strtotime( $log['created_at'] ?? '' ) ) ); ?></span>
							<span class="log-<?php echo esc_attr( $log['level'] ?? 'info' ); ?>"><?php echo esc_html( strtoupper( $log['level'] ?? '' ) ); ?></span>
							<span><?php echo esc_html( $log['message'] ?? '' ); ?></span>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php endif; ?>

		<!-- Navigation -->
		<div class="home-link">
			<a href="<?php echo esc_url( $actions['dashboard'] ); ?>">â† <?php esc_html_e( 'Back to SafeUpdate AI Dashboard', 'safeupdate' ); ?></a>
			&nbsp;&nbsp;|&nbsp;&nbsp;
			<a href="<?php echo esc_url( $actions['wp_plugins'] ); ?>"><?php esc_html_e( 'Manage Plugins', 'safeupdate' ); ?></a>
			&nbsp;&nbsp;|&nbsp;&nbsp;
			<a href="<?php echo esc_url( admin_url() ); ?>"><?php esc_html_e( 'WordPress Admin', 'safeupdate' ); ?></a>
		</div>

	</div><!-- .container -->
</body>
</html>
		<?php
	}

	/**
	 * Get a human-readable status message for the current action result.
	 *
	 * @param string $status Status slug.
	 * @return array{type:string,message:string}|null
	 */
	private static function getStatusMessage( string $status ): ?array {
		$messages = [
			'safe_mode_entered'   => [ 'type' => 'warning', 'message' => __( 'Safe mode activated. The last updated plugin has been isolated.', 'safeupdate' ) ],
			'safe_mode_exited'    => [ 'type' => 'success', 'message' => __( 'Safe mode exited. All isolated plugins have been restored.', 'safeupdate' ) ],
			'plugin_isolated'     => [ 'type' => 'warning', 'message' => __( 'Plugin has been temporarily deactivated.', 'safeupdate' ) ],
			'crash_counter_reset' => [ 'type' => 'success', 'message' => __( 'Crash counter has been reset.', 'safeupdate' ) ],
			'rollback_success'    => [ 'type' => 'success', 'message' => __( 'Rollback completed successfully.', 'safeupdate' ) ],
			'rollback_failed'     => [ 'type' => 'error', 'message' => __( 'Rollback failed. Check the activity logs for details.', 'safeupdate' ) ],
			'rollback_unavailable'=> [ 'type' => 'error', 'message' => __( 'Rollback unavailable â€” plugin not fully loaded. Try isolating the last plugin instead.', 'safeupdate' ) ],
			'no_restore_point'    => [ 'type' => 'error', 'message' => __( 'No restore point found for rollback. Try isolating the last updated plugin instead.', 'safeupdate' ) ],
			'rollback_error'      => [ 'type' => 'error', 'message' => __( 'An error occurred during rollback. Try isolating the last updated plugin instead.', 'safeupdate' ) ],
		];

		return $messages[ $status ] ?? null;
	}

	/**
	 * Get recent log entries for display on recovery page.
	 *
	 * Returns empty array if log system is unavailable.
	 *
	 * @return array<array<string,mixed>>
	 */
	private static function getRecentLogs(): array {
		try {
			if ( ! class_exists( '\SafeUpdateAI\Core\Plugin' )
				 || ! method_exists( '\SafeUpdateAI\Core\Plugin', 'getContainer' ) ) {
				return [];
			}

			$container = \SafeUpdateAI\Core\Plugin::getContainer();
			if ( ! $container ) {
				return [];
			}

			$log_manager = $container->make( \SafeUpdateAI\Logs\LogManager::class );
			return $log_manager->getRecent( 15, null, 'recovery' );

		} catch ( \Throwable $e ) {
			return [];
		}
	}
}
