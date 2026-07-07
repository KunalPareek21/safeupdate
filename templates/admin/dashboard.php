<?php
/**
 * Dashboard Page Template
 *
 * Overview: health scores, quick stats, recent activity.
 *
 * @package SafeUpdateAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load data.
/** @var \SafeUpdateAI\Core\Container $container */
$container     = \SafeUpdateAI\Core\Plugin::getContainer();
$health        = $container->make( \SafeUpdateAI\Health\SiteHealthAnalyzer::class );
$rollback      = $container->make( \SafeUpdateAI\Rollback\RollbackEngine::class );
$conflicts_svc = $container->make( \SafeUpdateAI\Conflicts\ConflictScanner::class );
$db            = $container->make( \SafeUpdateAI\Database\DatabaseManager::class );

$health_data     = $health->getLatestScores();
$restore_points  = $rollback->getRestorePoints( 5 );
$saved_conflicts = $conflicts_svc->getSavedConflicts( true, 5 );

// Pending updates count.
$update_plugins = get_site_transient( 'update_plugins' );
$pending_count  = ! empty( $update_plugins->response ) ? count( $update_plugins->response ) : 0;

// Recent update events.
$recent_updates = $db->getRows(
	'SAFEUPDATE_update_events',
	[],
	'created_at',
	'DESC',
	5
);

$stability   = (int) ( $health_data['stability_score'] ?? 85 );
$risk        = (int) ( $health_data['update_risk_score'] ?? 0 );
$trust       = (int) ( $health_data['plugin_trust_score'] ?? 90 );
?>

<div class="su-page-header">
	<div>
		<h1><?php esc_html_e( 'Dashboard', 'safeupdate' ); ?></h1>
		<p class="su-page-description"><?php esc_html_e( 'Overview of your site\'s update safety, health scores, and recent activity.', 'safeupdate' ); ?></p>
	</div>
	<div class="su-header-actions">
		<button class="su-btn su-btn-secondary su-btn-sm" data-action="scan-conflicts">
			<?php esc_html_e( 'Quick Scan', 'safeupdate' ); ?>
		</button>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=safeupdate-updates' ) ); ?>" class="su-btn su-btn-primary su-btn-sm">
			<?php
			printf(
				/* translators: %d: number of pending updates */
				esc_html( _n( '%d Update Available', '%d Updates Available', $pending_count, 'safeupdate' ) ),
				(int) $pending_count
			);
			?>
		</a>
	</div>
</div>

<!-- Stat Cards -->
<div class="su-stat-grid">
	<div class="su-stat-card <?php echo $pending_count > 0 ? 'su-stat-warning' : 'su-stat-success'; ?>">
		<div class="su-stat-value"><?php echo (int) $pending_count; ?></div>
		<div class="su-stat-label"><?php esc_html_e( 'Pending Updates', 'safeupdate' ); ?></div>
		<div class="su-stat-sublabel">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=safeupdate-updates' ) ); ?>"><?php esc_html_e( 'View all', 'safeupdate' ); ?></a>
		</div>
	</div>
	<div class="su-stat-card su-stat-info">
		<div class="su-stat-value"><?php echo count( $restore_points ); ?></div>
		<div class="su-stat-label"><?php esc_html_e( 'Restore Points', 'safeupdate' ); ?></div>
		<div class="su-stat-sublabel">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=safeupdate-restore' ) ); ?>"><?php esc_html_e( 'Manage', 'safeupdate' ); ?></a>
		</div>
	</div>
	<div class="su-stat-card <?php echo count( $saved_conflicts ) > 0 ? 'su-stat-warning' : 'su-stat-success'; ?>">
		<div class="su-stat-value"><?php echo count( $saved_conflicts ); ?></div>
		<div class="su-stat-label"><?php esc_html_e( 'Active Conflicts', 'safeupdate' ); ?></div>
		<div class="su-stat-sublabel">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=safeupdate-conflicts' ) ); ?>"><?php esc_html_e( 'View', 'safeupdate' ); ?></a>
		</div>
	</div>
	<div class="su-stat-card <?php echo $stability >= 75 ? 'su-stat-success' : ( $stability >= 50 ? 'su-stat-warning' : 'su-stat-error' ); ?>">
		<div class="su-stat-value"><?php echo (int) $stability; ?></div>
		<div class="su-stat-label"><?php esc_html_e( 'Stability Score', 'safeupdate' ); ?></div>
		<div class="su-stat-sublabel">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=safeupdate-health' ) ); ?>"><?php esc_html_e( 'Details', 'safeupdate' ); ?></a>
		</div>
	</div>
</div>

<!-- Health Scores + Recent Activity -->
<div class="su-grid su-grid-2" style="gap:20px;">

	<!-- Health Scores Card -->
	<div class="su-card">
		<div class="su-card-header">
			<h2><?php esc_html_e( 'Site Health Scores', 'safeupdate' ); ?></h2>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=safeupdate-health' ) ); ?>" class="su-btn su-btn-secondary su-btn-sm"><?php esc_html_e( 'Full Report', 'safeupdate' ); ?></a>
		</div>
		<div class="su-card-body" style="display:flex; justify-content:space-around; align-items:center; flex-wrap:wrap; gap:16px; padding: 24px;">
			<div class="su-score-card">
				<div class="su-score-ring" data-score-ring="<?php echo (int) $stability; ?>"></div>
				<div class="su-score-ring-label"><?php esc_html_e( 'Stability', 'safeupdate' ); ?></div>
			</div>
			<div class="su-score-card">
				<?php
				// Invert risk score for display (high risk = low score visually).
				$risk_display = max( 0, 100 - $risk );
				?>
				<div class="su-score-ring" data-score-ring="<?php echo (int) $risk_display; ?>"></div>
				<div class="su-score-ring-label"><?php esc_html_e( 'Update Safety', 'safeupdate' ); ?></div>
			</div>
			<div class="su-score-card">
				<div class="su-score-ring" data-score-ring="<?php echo (int) $trust; ?>"></div>
				<div class="su-score-ring-label"><?php esc_html_e( 'Plugin Trust', 'safeupdate' ); ?></div>
			</div>
		</div>
	</div>

	<!-- Recent Updates Card -->
	<div class="su-card">
		<div class="su-card-header">
			<h2><?php esc_html_e( 'Recent Update Events', 'safeupdate' ); ?></h2>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=safeupdate-logs' ) ); ?>" class="su-btn su-btn-secondary su-btn-sm"><?php esc_html_e( 'All Logs', 'safeupdate' ); ?></a>
		</div>
		<div class="su-card-body" style="padding:0;">
			<?php if ( empty( $recent_updates ) ) : ?>
				<div class="su-empty-state">
					<div class="su-empty-state-icon">ðŸ“‹</div>
					<div class="su-empty-state-title"><?php esc_html_e( 'No update events yet', 'safeupdate' ); ?></div>
					<div class="su-empty-state-desc"><?php esc_html_e( 'Update events will appear here after you run your first safe update.', 'safeupdate' ); ?></div>
				</div>
			<?php else : ?>
				<table class="su-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Plugin', 'safeupdate' ); ?></th>
							<th><?php esc_html_e( 'Version', 'safeupdate' ); ?></th>
							<th><?php esc_html_e( 'Status', 'safeupdate' ); ?></th>
							<th><?php esc_html_e( 'Date', 'safeupdate' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $recent_updates as $event ) : ?>
							<?php
							$status_class = 'completed' === $event['status'] ? 'su-badge-success' : ( 'failed' === $event['status'] ? 'su-badge-error' : 'su-badge-neutral' );
							?>
							<tr>
								<td class="su-truncate" style="max-width:120px;"><?php echo esc_html( $event['entity_slug'] ?? '' ); ?></td>
								<td>
									<span class="su-version"><?php echo esc_html( $event['version_before'] ?? 'â€”' ); ?></span>
									<?php if ( ! empty( $event['version_after'] ) ) : ?>
										<span class="su-version-arrow"> â†’ </span>
										<span class="su-version"><?php echo esc_html( $event['version_after'] ); ?></span>
									<?php endif; ?>
								</td>
								<td><span class="su-badge <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( ucfirst( $event['status'] ?? '' ) ); ?></span></td>
								<td class="su-text-muted su-text-small"><?php echo esc_html( date_i18n( 'M j, g:ia', strtotime( $event['created_at'] ?? '' ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>

</div><!-- .su-grid -->

<!-- Environment Info -->
<div class="su-card su-mt">
	<div class="su-card-header">
		<h2><?php esc_html_e( 'Environment', 'safeupdate' ); ?></h2>
	</div>
	<div class="su-card-body">
		<div style="display:grid; grid-template-columns: repeat(3, 1fr); gap: 8px 32px;">
			<?php
			$env_items = [
				__( 'WordPress', 'safeupdate' ) => get_bloginfo( 'version' ),
				__( 'PHP', 'safeupdate' )        => PHP_VERSION,
				__( 'SafeUpdate AI', 'safeupdate' ) => SAFEUPDATE_VERSION,
				__( 'Memory Limit', 'safeupdate' ) => ini_get( 'memory_limit' ),
				__( 'Max Execution', 'safeupdate' ) => ini_get( 'max_execution_time' ) . 's',
				__( 'Multisite', 'safeupdate' )  => is_multisite() ? __( 'Yes', 'safeupdate' ) : __( 'No', 'safeupdate' ),
			];
			foreach ( $env_items as $label => $value ) : ?>
				<div>
					<span class="su-text-muted su-text-small"><?php echo esc_html( $label ); ?>: </span>
					<strong><?php echo esc_html( $value ); ?></strong>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</div>
