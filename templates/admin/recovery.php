<?php
/**
 * Recovery Center Page Template
 *
 * Status, recovery actions, crash detection, and safe mode controls.
 *
 * @package SafeUpdateAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$safe_mode      = (bool) get_option( 'SAFEUPDATE_recovery_mode', false );
$crash_count    = (int) get_transient( 'SAFEUPDATE_crash_count' );
$isolated       = get_option( 'SAFEUPDATE_isolated_plugin', '' );
$last_update    = get_option( 'SAFEUPDATE_last_update', '' );

$recovery_base_url = add_query_arg(
	[ 'safeupdate_recovery' => '1' ],
	admin_url( 'admin.php' )
);

// Load recent rollback history.
$container = \SafeUpdateAI\Core\Plugin::getContainer();
$db        = $container->make( \SafeUpdateAI\Database\DatabaseManager::class );

$recent_rollbacks = $db->getRows(
	'SAFEUPDATE_update_events',
	[ 'rollback_performed' => 1 ],
	'created_at',
	'DESC',
	5
);
?>

<div class="su-page-header">
	<div>
		<h1><?php esc_html_e( 'Recovery Center', 'safeupdate' ); ?></h1>
		<p class="su-page-description"><?php esc_html_e( 'Emergency recovery tools, safe mode controls, and crash loop detection.', 'safeupdate' ); ?></p>
	</div>
</div>

<!-- Recovery Status Banner -->
<div class="su-recovery-status <?php echo $safe_mode ? 'su-notice su-notice-critical' : ''; ?>" style="margin-bottom:20px;">
	<div class="su-recovery-icon <?php echo $safe_mode ? 'su-recovery-critical' : ''; ?>">
		<?php echo $safe_mode ? 'ðŸ›¡' : 'âœ…'; ?>
	</div>
	<div class="su-recovery-info">
		<?php if ( $safe_mode ) : ?>
			<h3><?php esc_html_e( 'Safe Mode Active', 'safeupdate' ); ?></h3>
			<p>
				<?php
				if ( $isolated ) {
					printf(
						/* translators: %s: plugin slug */
						esc_html__( 'Plugin "%s" is isolated. Restore it from here when your site is stable.', 'safeupdate' ),
						esc_html( $isolated )
					);
				} else {
					esc_html_e( 'Safe mode is active. No plugins are currently isolated.', 'safeupdate' );
				}
				?>
			</p>
		<?php else : ?>
			<h3><?php esc_html_e( 'System Normal', 'safeupdate' ); ?></h3>
			<p><?php esc_html_e( 'No recovery actions are currently active. Your site is operating normally.', 'safeupdate' ); ?></p>
		<?php endif; ?>
	</div>
	<div class="su-recovery-actions">
		<?php if ( $safe_mode ) : ?>
			<button class="su-btn su-btn-success" data-action="exit-safe-mode">
				<?php esc_html_e( 'Exit Safe Mode', 'safeupdate' ); ?>
			</button>
		<?php else : ?>
			<button class="su-btn su-btn-danger" data-action="enter-safe-mode">
				<?php esc_html_e( 'Enter Safe Mode', 'safeupdate' ); ?>
			</button>
		<?php endif; ?>
	</div>
</div>

<!-- Info Grid -->
<div class="su-grid su-grid-3 su-mb">
	<div class="su-card">
		<div class="su-card-header"><h2><?php esc_html_e( 'Crash Detection', 'safeupdate' ); ?></h2></div>
		<div class="su-card-body" style="text-align:center;">
			<div style="font-size:36px; font-weight:700; color: <?php echo $crash_count >= 3 ? '#cc1818' : ( $crash_count > 0 ? '#996800' : '#1a9c3e' ); ?>;">
				<?php echo (int) $crash_count; ?>
			</div>
			<div class="su-text-muted su-text-small"><?php esc_html_e( 'Consecutive crash count', 'safeupdate' ); ?></div>
			<?php if ( $crash_count > 0 ) : ?>
				<div class="su-badge <?php echo $crash_count >= 3 ? 'su-badge-critical' : 'su-badge-warning'; ?> su-mt-sm">
					<?php echo $crash_count >= 3 ? esc_html__( 'Crash Loop Detected', 'safeupdate' ) : esc_html__( 'Unstable', 'safeupdate' ); ?>
				</div>
				<?php
				$reset_url = wp_nonce_url(
					add_query_arg(
						[
							'safeupdate_recovery' => '1',
							'safeupdate_action'   => 'reset_crash_counter',
						],
						admin_url( 'admin.php' )
					),
					'safeupdate_recovery'
				);
				?>
				<a href="<?php echo esc_url( $reset_url ); ?>" class="su-btn su-btn-secondary su-btn-sm su-mt-sm">
					<?php esc_html_e( 'Reset Counter', 'safeupdate' ); ?>
				</a>
			<?php else : ?>
				<div class="su-badge su-badge-success su-mt-sm"><?php esc_html_e( 'Stable', 'safeupdate' ); ?></div>
			<?php endif; ?>
		</div>
	</div>
	<div class="su-card">
		<div class="su-card-header"><h2><?php esc_html_e( 'Last Updated Plugin', 'safeupdate' ); ?></h2></div>
		<div class="su-card-body" style="text-align:center;">
			<?php if ( $last_update ) : ?>
				<code class="su-code" style="font-size:13px;"><?php echo esc_html( $last_update ); ?></code>
				<div class="su-text-muted su-text-small su-mt-sm"><?php esc_html_e( 'This plugin will be isolated if safe mode is triggered.', 'safeupdate' ); ?></div>
				<?php
				$isolate_url = wp_nonce_url(
					add_query_arg(
						[
							'safeupdate_recovery' => '1',
							'safeupdate_action'   => 'disable_last_plugin',
						],
						admin_url( 'admin.php' )
					),
					'safeupdate_recovery'
				);
				?>
				<?php if ( $pd['can_manage'] ) : ?>
					<a href="<?php echo esc_url( $isolate_url ); ?>" class="su-btn su-btn-danger su-btn-sm su-mt-sm">
						<?php esc_html_e( 'Isolate Now', 'safeupdate' ); ?>
					</a>
				<?php endif; ?>
			<?php else : ?>
				<div class="su-text-muted"><?php esc_html_e( 'No updates tracked yet.', 'safeupdate' ); ?></div>
			<?php endif; ?>
		</div>
	</div>
	<div class="su-card">
		<div class="su-card-header"><h2><?php esc_html_e( 'Emergency Recovery', 'safeupdate' ); ?></h2></div>
		<div class="su-card-body">
			<p class="su-text-small su-text-muted"><?php esc_html_e( 'If wp-admin becomes inaccessible, use this direct URL to access recovery tools:', 'safeupdate' ); ?></p>
			<?php
			$recovery_url = add_query_arg(
				[ 'safeupdate_recovery' => '1' ],
				admin_url( 'admin.php' )
			);
			?>
			<code class="su-code" style="display:block; word-break:break-all; margin:8px 0; padding:8px; font-size:11px;">
				<?php echo esc_html( $recovery_url ); ?>
			</code>
			<a href="<?php echo esc_url( $recovery_url ); ?>" class="su-btn su-btn-secondary su-btn-sm" target="_blank">
				<?php esc_html_e( 'Open Recovery Page', 'safeupdate' ); ?>
			</a>
		</div>
	</div>
</div>

<!-- Quick Recovery Actions -->
<?php if ( $pd['can_manage'] ) : ?>
<div class="su-card su-mb">
	<div class="su-card-header">
		<h2><?php esc_html_e( 'Quick Recovery Actions', 'safeupdate' ); ?></h2>
	</div>
	<div class="su-card-body">
		<div style="display:grid; grid-template-columns: repeat(3, 1fr); gap:12px;">
			<?php
			$actions = [
				[
					'label'   => __( 'Rollback Latest Update', 'safeupdate' ),
					'desc'    => __( 'Rollback to the restore point created before the most recent update.', 'safeupdate' ),
					'action'  => 'rollback_latest',
					'class'   => 'su-btn-primary',
					'icon'    => 'â†©',
				],
				[
					'label'   => __( 'Disable Last Plugin', 'safeupdate' ),
					'desc'    => __( 'Temporarily deactivate the most recently updated plugin.', 'safeupdate' ),
					'action'  => 'disable_last_plugin',
					'class'   => 'su-btn-danger',
					'icon'    => 'ðŸ”Œ',
				],
				[
					'label'   => __( 'View Diagnostics', 'safeupdate' ),
					'desc'    => __( 'Show full system diagnostic report including crash count and recovery history.', 'safeupdate' ),
					'action'  => 'show_diagnostics',
					'class'   => 'su-btn-secondary',
					'icon'    => 'ðŸ”',
				],
			];
			foreach ( $actions as $act ) :
				$url = wp_nonce_url(
					add_query_arg(
						[
							'safeupdate_recovery' => '1',
							'safeupdate_action'   => $act['action'],
						],
						admin_url( 'admin.php' )
					),
					'safeupdate_recovery'
				);
			?>
				<div class="su-card" style="box-shadow:none;">
					<div class="su-card-body" style="text-align:center; padding:20px;">
						<div style="font-size:28px; margin-bottom:8px;"><?php echo esc_html( $act['icon'] ); ?></div>
						<div class="su-font-bold" style="margin-bottom:6px;"><?php echo esc_html( $act['label'] ); ?></div>
						<p class="su-text-muted su-text-small" style="margin:0 0 12px;"><?php echo esc_html( $act['desc'] ); ?></p>
						<a href="<?php echo esc_url( $url ); ?>" class="su-btn su-btn-sm <?php echo esc_attr( $act['class'] ); ?>">
							<?php echo esc_html( $act['label'] ); ?>
						</a>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</div>
<?php endif; ?>

<!-- Recent Rollbacks -->
<div class="su-card">
	<div class="su-card-header">
		<h2><?php esc_html_e( 'Recent Rollback Events', 'safeupdate' ); ?></h2>
	</div>
	<div class="su-card-body" style="padding:0;">
		<?php if ( empty( $recent_rollbacks ) ) : ?>
			<div class="su-empty-state">
				<div class="su-empty-state-icon">ðŸ“‹</div>
				<div class="su-empty-state-title"><?php esc_html_e( 'No rollbacks performed yet', 'safeupdate' ); ?></div>
			</div>
		<?php else : ?>
			<table class="su-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Plugin', 'safeupdate' ); ?></th>
						<th><?php esc_html_e( 'Version', 'safeupdate' ); ?></th>
						<th><?php esc_html_e( 'Date', 'safeupdate' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $recent_rollbacks as $rb ) : ?>
						<tr>
							<td><?php echo esc_html( $rb['entity_slug'] ?? '' ); ?></td>
							<td><span class="su-version"><?php echo esc_html( $rb['version_before'] ?? '' ); ?></span></td>
							<td class="su-text-muted su-text-small"><?php echo esc_html( date_i18n( 'M j, Y g:i a', strtotime( $rb['created_at'] ?? '' ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
</div>
