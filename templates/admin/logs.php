<?php
/**
 * Activity Logs Page Template
 *
 * Filterable view of structured activity logs.
 *
 * @package SafeUpdateAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$container  = \SafeUpdateAI\Core\Plugin::getContainer();
$log_manager = $container->make( \SafeUpdateAI\Logs\LogManager::class );

// phpcs:disable WordPress.Security.NonceVerification
$filter_level   = isset( $_GET['log_level'] )   ? sanitize_text_field( $_GET['log_level'] )   : '';
$filter_context = isset( $_GET['log_context'] ) ? sanitize_text_field( $_GET['log_context'] ) : '';
// phpcs:enable WordPress.Security.NonceVerification

$logs = $log_manager->getRecent( 100, $filter_level ?: null, $filter_context ?: null );

$levels   = [ '', 'info', 'warning', 'error', 'critical', 'debug' ];
$contexts = [ '', 'rollback', 'update', 'conflicts', 'ai', 'recovery', 'general' ];
?>

<div class="su-page-header">
	<div>
		<h1><?php esc_html_e( 'Activity Logs', 'safeupdate' ); ?></h1>
		<p class="su-page-description"><?php esc_html_e( 'Structured event log for updates, rollbacks, conflicts, and recovery actions.', 'safeupdate' ); ?></p>
	</div>
</div>

<!-- Filters -->
<div class="su-card su-mb">
	<div class="su-card-body">
		<form id="su-log-filter-form" method="GET" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
			<input type="hidden" name="page" value="safeupdate-logs">

			<label for="log_level" class="su-text-small su-font-bold"><?php esc_html_e( 'Level:', 'safeupdate' ); ?></label>
			<select id="log_level" name="log_level" class="su-select" style="max-width:130px;">
				<?php foreach ( $levels as $lvl ) : ?>
					<option value="<?php echo esc_attr( $lvl ); ?>" <?php selected( $filter_level, $lvl ); ?>>
						<?php echo $lvl ? esc_html( ucfirst( $lvl ) ) : esc_html__( 'All Levels', 'safeupdate' ); ?>
					</option>
				<?php endforeach; ?>
			</select>

			<label for="log_context" class="su-text-small su-font-bold"><?php esc_html_e( 'Context:', 'safeupdate' ); ?></label>
			<select id="log_context" name="log_context" class="su-select" style="max-width:150px;">
				<?php foreach ( $contexts as $ctx ) : ?>
					<option value="<?php echo esc_attr( $ctx ); ?>" <?php selected( $filter_context, $ctx ); ?>>
						<?php echo $ctx ? esc_html( ucfirst( $ctx ) ) : esc_html__( 'All Contexts', 'safeupdate' ); ?>
					</option>
				<?php endforeach; ?>
			</select>

			<button type="submit" class="su-btn su-btn-primary su-btn-sm"><?php esc_html_e( 'Filter', 'safeupdate' ); ?></button>
			<?php if ( $filter_level || $filter_context ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=safeupdate-logs' ) ); ?>" class="su-btn su-btn-secondary su-btn-sm"><?php esc_html_e( 'Clear', 'safeupdate' ); ?></a>
			<?php endif; ?>

			<span class="su-text-muted su-text-small" style="margin-left:auto;">
				<?php
				printf(
					/* translators: %d: count of log entries */
					esc_html( _n( 'Showing %d entry', 'Showing %d entries', count( $logs ), 'safeupdate' ) ),
					count( $logs )
				);
				?>
			</span>
		</form>
	</div>
</div>

<!-- Log List -->
<div class="su-card">
	<div class="su-card-body" style="padding:0;">
		<?php if ( empty( $logs ) ) : ?>
			<div class="su-empty-state">
				<div class="su-empty-state-icon">ðŸ“‹</div>
				<div class="su-empty-state-title"><?php esc_html_e( 'No log entries found', 'safeupdate' ); ?></div>
				<div class="su-empty-state-desc"><?php esc_html_e( 'Log entries will appear here as the plugin records events.', 'safeupdate' ); ?></div>
			</div>
		<?php else : ?>
			<ul class="su-log-list">
				<li class="su-log-entry" style="background:#f6f7f7; font-weight:600; font-size:11px; text-transform:uppercase; letter-spacing:.04em; padding-top:10px; padding-bottom:10px;">
					<span><?php esc_html_e( 'Time', 'safeupdate' ); ?></span>
					<span><?php esc_html_e( 'Level', 'safeupdate' ); ?></span>
					<span><?php esc_html_e( 'Context', 'safeupdate' ); ?></span>
					<span><?php esc_html_e( 'Message', 'safeupdate' ); ?></span>
				</li>
				<?php foreach ( $logs as $log ) : ?>
					<li class="su-log-entry">
						<span class="su-log-time">
							<?php echo esc_html( date_i18n( 'M j g:i:sa', strtotime( $log['created_at'] ?? '' ) ) ); ?>
						</span>
						<span class="su-log-level su-log-level-<?php echo esc_attr( $log['level'] ?? 'info' ); ?>">
							<?php echo esc_html( strtoupper( $log['level'] ?? 'info' ) ); ?>
						</span>
						<span class="su-log-context">
							<?php echo esc_html( $log['context'] ?? '' ); ?>
						</span>
						<span class="su-log-message">
							<?php echo esc_html( $log['message'] ?? '' ); ?>
							<?php
							if ( ! empty( $log['data'] ) ) :
								$extra = is_string( $log['data'] ) ? json_decode( $log['data'], true ) : $log['data'];
								if ( ! empty( $extra ) ) : ?>
									<details style="display:inline; margin-left:4px;">
										<summary style="cursor:pointer; color:#646970; font-size:11px;">[data]</summary>
										<pre style="font-size:11px; background:#f6f7f7; padding:4px 8px; border-radius:4px; margin:4px 0 0; max-width:400px; overflow:auto;"><?php echo esc_html( wp_json_encode( $extra, JSON_PRETTY_PRINT ) ); ?></pre>
									</details>
							<?php endif; endif; ?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
</div>
