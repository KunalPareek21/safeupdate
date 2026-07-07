<?php
/**
 * Safe Updates Page Template
 *
 * Lists all pending plugin/theme/core updates with risk scores.
 * Allows safe update execution with restore point creation.
 *
 * @package SafeUpdateAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$container = \SafeUpdateAI\Core\Plugin::getContainer();
$analyzer  = $container->make( \SafeUpdateAI\Updates\UpdateRiskAnalyzer::class );

$report = $analyzer->analyzeAllPendingUpdates();
$items  = $report['updates'] ?? [];
?>

<div class="su-page-header">
	<div>
		<h1><?php esc_html_e( 'Safe Updates', 'safeupdate' ); ?></h1>
		<p class="su-page-description"><?php esc_html_e( 'Review risk scores before updating. A restore point is automatically created before each update.', 'safeupdate' ); ?></p>
	</div>
	<div class="su-header-actions">
		<button class="su-btn su-btn-secondary" data-action="create-restore-point">
			<?php esc_html_e( 'Create Restore Point', 'safeupdate' ); ?>
		</button>
	</div>
</div>

<div class="su-notice su-notice-info" style="margin-bottom:20px;">
	<span class="su-notice-icon">â„¹</span>
	<div>
		<strong><?php esc_html_e( 'How Safe Updates Work:', 'safeupdate' ); ?></strong>
		<?php esc_html_e( 'Clicking "Safe Update" will (1) analyze risk, (2) create a restore point, (3) run the update. If the update fails, automatic rollback can be triggered from the Recovery Center.', 'safeupdate' ); ?>
	</div>
</div>

<?php if ( empty( $items ) ) : ?>
	<div class="su-card">
		<div class="su-card-body">
			<div class="su-empty-state">
				<div class="su-empty-state-icon">âœ…</div>
				<div class="su-empty-state-title"><?php esc_html_e( 'All plugins and themes are up to date', 'safeupdate' ); ?></div>
				<div class="su-empty-state-desc"><?php esc_html_e( 'No pending updates found. Check back after WordPress discovers new updates.', 'safeupdate' ); ?></div>
			</div>
		</div>
	</div>
<?php else : ?>
	<div class="su-card">
		<div class="su-card-header">
			<h2>
				<?php
				printf(
					/* translators: %d: count of pending updates */
					esc_html( _n( '%d Pending Update', '%d Pending Updates', count( $items ), 'safeupdate' ) ),
					count( $items )
				);
				?>
			</h2>
		</div>
		<div class="su-card-body" style="padding:0;">
			<div class="su-table-wrap">
				<table class="su-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Plugin / Theme', 'safeupdate' ); ?></th>
							<th><?php esc_html_e( 'Type', 'safeupdate' ); ?></th>
							<th><?php esc_html_e( 'Version Change', 'safeupdate' ); ?></th>
							<th><?php esc_html_e( 'Risk Score', 'safeupdate' ); ?></th>
							<th><?php esc_html_e( 'Risk Level', 'safeupdate' ); ?></th>
							<th class="su-col-actions"><?php esc_html_e( 'Actions', 'safeupdate' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $items as $item ) : ?>
							<?php
							$risk_level = $item['risk_level'] ?? 'low';
							$risk_class = 'su-badge su-risk-' . esc_attr( $risk_level );
							$score      = (int) ( $item['risk_score'] ?? 0 );
							$type       = $item['type'] ?? 'plugin';
							$slug       = $item['slug'] ?? '';
							$name       = $item['name'] ?? $slug;
							?>
							<tr>
								<td>
									<div class="su-plugin-name"><?php echo esc_html( $name ); ?></div>
									<div class="su-text-muted su-text-small"><?php echo esc_html( $slug ); ?></div>
								</td>
								<td>
									<span class="su-badge su-badge-neutral"><?php echo esc_html( ucfirst( $type ) ); ?></span>
								</td>
								<td>
									<span class="su-version"><?php echo esc_html( $item['version_from'] ?? 'â€”' ); ?></span>
									<span class="su-version-arrow"> â†’ </span>
									<span class="su-version"><?php echo esc_html( $item['version_to'] ?? 'â€”' ); ?></span>
								</td>
								<td>
									<div class="su-flex-center su-gap-sm">
										<div class="su-progress-wrap" style="width:60px;">
											<div class="su-progress-bar <?php echo $score >= 75 ? 'su-progress-bar-error' : ( $score >= 50 ? 'su-progress-bar-warning' : 'su-progress-bar-success' ); ?>" style="width:<?php echo (int) $score; ?>%"></div>
										</div>
										<span class="su-text-small"><?php echo (int) $score; ?></span>
									</div>
								</td>
								<td>
									<span class="<?php echo esc_attr( $risk_class ); ?>"><?php echo esc_html( ucfirst( $risk_level ) ); ?></span>
								</td>
								<td class="su-col-actions">
									<?php if ( 'plugin' === $type && $pd['can_update'] ) : ?>
										<button class="su-btn su-btn-primary su-btn-sm"
												data-action="safe-update"
												data-id="<?php echo esc_attr( $slug ); ?>"
												<?php echo 'critical' === $risk_level ? 'title="' . esc_attr__( 'High risk â€” proceed with caution', 'safeupdate' ) . '"' : ''; ?>>
											<?php esc_html_e( 'Safe Update', 'safeupdate' ); ?>
										</button>
									<?php else : ?>
										<a href="<?php echo esc_url( admin_url( 'update-core.php' ) ); ?>" class="su-btn su-btn-secondary su-btn-sm">
											<?php esc_html_e( 'Update via WP', 'safeupdate' ); ?>
										</a>
									<?php endif; ?>
								</td>
							</tr>
							<?php if ( ! empty( $item['factors'] ) ) : ?>
							<tr style="background: #fafbfc;">
								<td colspan="6" style="padding: 8px 24px 12px; border-bottom: 1px solid #e2e4e7;">
									<details>
										<summary class="su-text-small su-text-muted" style="cursor:pointer;"><?php esc_html_e( 'Risk factors', 'safeupdate' ); ?></summary>
										<ul style="margin: 8px 0 0; padding: 0 0 0 20px;">
											<?php foreach ( $item['factors'] as $factor ) : ?>
												<li class="su-text-small"><?php echo esc_html( $factor ); ?></li>
											<?php endforeach; ?>
										</ul>
									</details>
								</td>
							</tr>
							<?php endif; ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
	</div>
<?php endif; ?>
