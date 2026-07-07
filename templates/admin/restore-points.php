<?php
/**
 * Restore Points Page Template
 *
 * Timeline view of restore points with rollback/delete actions.
 *
 * @package SafeUpdateAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$container      = \SafeUpdateAI\Core\Plugin::getContainer();
$rollback_engine = $container->make( \SafeUpdateAI\Rollback\RollbackEngine::class );
$restore_points  = $rollback_engine->getRestorePoints( 20 );
?>

<div class="su-page-header">
	<div>
		<h1><?php esc_html_e( 'Restore Points', 'safeupdate' ); ?></h1>
		<p class="su-page-description"><?php esc_html_e( 'Snapshots of your site\'s plugin/theme state. Roll back to any point with one click.', 'safeupdate' ); ?></p>
	</div>
	<div class="su-header-actions">
		<?php if ( $pd['can_manage'] ) : ?>
			<button class="su-btn su-btn-primary" data-action="create-restore-point">
				<?php esc_html_e( '+ Create Restore Point', 'safeupdate' ); ?>
			</button>
		<?php endif; ?>
	</div>
</div>

<div class="su-notice su-notice-info" style="margin-bottom:20px;">
	<span class="su-notice-icon">â„¹</span>
	<div>
		<?php esc_html_e( 'Restore points capture plugin activation states, theme, and critical site settings. They do not include database content or file modifications.', 'safeupdate' ); ?>
	</div>
</div>

<?php if ( empty( $restore_points ) ) : ?>
	<div class="su-card">
		<div class="su-card-body">
			<div class="su-empty-state">
				<div class="su-empty-state-icon">ðŸ”–</div>
				<div class="su-empty-state-title"><?php esc_html_e( 'No restore points yet', 'safeupdate' ); ?></div>
				<div class="su-empty-state-desc">
					<?php esc_html_e( 'Restore points are created automatically before each safe update. You can also create one manually.', 'safeupdate' ); ?>
				</div>
				<?php if ( $pd['can_manage'] ) : ?>
					<button class="su-btn su-btn-primary su-mt-sm" data-action="create-restore-point">
						<?php esc_html_e( 'Create First Restore Point', 'safeupdate' ); ?>
					</button>
				<?php endif; ?>
			</div>
		</div>
	</div>
<?php else : ?>
	<div class="su-card">
		<div class="su-card-header">
			<h2>
				<?php
				printf(
					/* translators: %d: count */
					esc_html( _n( '%d Restore Point', '%d Restore Points', count( $restore_points ), 'safeupdate' ) ),
					count( $restore_points )
				);
				?>
			</h2>
		</div>
		<div class="su-card-body" style="padding: 24px;">
			<div class="su-timeline">
				<?php foreach ( $restore_points as $point ) : ?>
					<?php
					$type_label = [
						'pre_update'   => __( 'Pre-Update', 'safeupdate' ),
						'manual'       => __( 'Manual', 'safeupdate' ),
						'pre_rollback' => __( 'Pre-Rollback Safety', 'safeupdate' ),
					][ $point['type'] ?? '' ] ?? __( 'Restore Point', 'safeupdate' );

					$dot_class = 'pre_rollback' === ( $point['type'] ?? '' )
						? 'su-timeline-dot su-timeline-dot-warning'
						: 'su-timeline-dot su-timeline-dot-success';
					?>
					<div class="su-timeline-item" data-restore-point="<?php echo (int) $point['id']; ?>">
						<div class="<?php echo esc_attr( $dot_class ); ?>"></div>
						<div class="su-timeline-content">
							<div class="su-flex-between">
								<div>
									<div class="su-timeline-title">
										<?php echo esc_html( $point['name'] ?? __( 'Restore Point', 'safeupdate' ) ); ?>
									</div>
									<div class="su-timeline-meta">
										<span class="su-badge su-badge-neutral"><?php echo esc_html( $type_label ); ?></span>
										<span class="su-text-muted"><?php echo esc_html( date_i18n( 'M j, Y g:i a', strtotime( $point['created_at'] ?? '' ) ) ); ?></span>
										<?php if ( ! empty( $point['description'] ) ) : ?>
											<span class="su-text-muted"><?php echo esc_html( $point['description'] ); ?></span>
										<?php endif; ?>
									</div>
								</div>
								<div class="su-timeline-actions">
									<?php if ( $pd['can_manage'] ) : ?>
										<button class="su-btn su-btn-secondary su-btn-sm"
												data-action="dry-run-rollback"
												data-id="<?php echo (int) $point['id']; ?>">
											<?php esc_html_e( 'Preview', 'safeupdate' ); ?>
										</button>
										<button class="su-btn su-btn-primary su-btn-sm"
												data-action="rollback"
												data-id="<?php echo (int) $point['id']; ?>">
											<?php esc_html_e( 'Rollback', 'safeupdate' ); ?>
										</button>
										<button class="su-btn su-btn-danger su-btn-sm"
												data-action="delete-restore-point"
												data-id="<?php echo (int) $point['id']; ?>">
											<?php esc_html_e( 'Delete', 'safeupdate' ); ?>
										</button>
									<?php endif; ?>
								</div>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</div>
<?php endif; ?>
