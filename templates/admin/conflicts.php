<?php
/**
 * Conflict Detection Page Template
 *
 * Shows detected plugin/theme conflicts with severity levels.
 *
 * @package SafeUpdateAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$container    = \SafeUpdateAI\Core\Plugin::getContainer();
$scanner      = $container->make( \SafeUpdateAI\Conflicts\ConflictScanner::class );
$conflicts    = $scanner->getSavedConflicts( true, 50 );
$conflict_map = [
	'hook_conflict'       => __( 'Hook Conflict', 'safeupdate' ),
	'js_asset_conflict'   => __( 'JS Asset Conflict', 'safeupdate' ),
	'duplicate_library'   => __( 'Duplicate Library', 'safeupdate' ),
	'memory_risk'         => __( 'Memory Risk', 'safeupdate' ),
	'woocommerce_conflict' => __( 'WooCommerce Conflict', 'safeupdate' ),
	'elementor_conflict'  => __( 'Elementor Conflict', 'safeupdate' ),
	'abandoned_plugin'    => __( 'Abandoned Plugin', 'safeupdate' ),
	'php_incompatibility' => __( 'PHP Incompatibility', 'safeupdate' ),
];
?>

<div class="su-page-header">
	<div>
		<h1><?php esc_html_e( 'Conflict Detection', 'safeupdate' ); ?></h1>
		<p class="su-page-description"><?php esc_html_e( 'Deterministic analysis of plugin/theme conflicts, duplicate assets, and incompatibilities.', 'safeupdate' ); ?></p>
	</div>
	<div class="su-header-actions">
		<button class="su-btn su-btn-primary" data-action="scan-conflicts">
			<?php esc_html_e( 'Run Conflict Scan', 'safeupdate' ); ?>
		</button>
	</div>
</div>

<div class="su-notice su-notice-info" style="margin-bottom:20px;">
	<span class="su-notice-icon">â„¹</span>
	<div>
		<?php esc_html_e( 'All conflict analysis is deterministic â€” it examines your actual WordPress state. No AI or guesswork involved. Results reflect real measurements: hooks, scripts, memory, PHP requirements.', 'safeupdate' ); ?>
	</div>
</div>

<?php if ( empty( $conflicts ) ) : ?>
	<div class="su-card">
		<div class="su-card-body">
			<div class="su-empty-state">
				<div class="su-empty-state-icon">âœ…</div>
				<div class="su-empty-state-title"><?php esc_html_e( 'No conflicts detected', 'safeupdate' ); ?></div>
				<div class="su-empty-state-desc">
					<?php esc_html_e( 'Run a scan to check for plugin conflicts, duplicate JS libraries, PHP incompatibilities, and memory risks.', 'safeupdate' ); ?>
				</div>
				<button class="su-btn su-btn-primary su-mt-sm" data-action="scan-conflicts">
					<?php esc_html_e( 'Run Conflict Scan', 'safeupdate' ); ?>
				</button>
			</div>
		</div>
	</div>
<?php else : ?>
	<!-- Summary badges -->
	<?php
	$by_severity = [];
	foreach ( $conflicts as $c ) {
		$sev = $c['severity'] ?? 'low';
		$by_severity[ $sev ] = ( $by_severity[ $sev ] ?? 0 ) + 1;
	}
	?>
	<div style="display:flex; gap:8px; margin-bottom:16px; flex-wrap:wrap;">
		<?php foreach ( [ 'critical', 'high', 'medium', 'low' ] as $sev ) : ?>
			<?php if ( ! empty( $by_severity[ $sev ] ) ) : ?>
				<span class="su-badge su-badge-<?php echo 'critical' === $sev ? 'critical' : ( 'high' === $sev ? 'error' : ( 'medium' === $sev ? 'warning' : 'neutral' ) ); ?>">
					<?php echo (int) $by_severity[ $sev ]; ?> <?php echo esc_html( ucfirst( $sev ) ); ?>
				</span>
			<?php endif; ?>
		<?php endforeach; ?>
	</div>

	<div class="su-card">
		<div class="su-card-header">
			<h2>
				<?php
				printf(
					/* translators: %d: count */
					esc_html( _n( '%d Conflict Found', '%d Conflicts Found', count( $conflicts ), 'safeupdate' ) ),
					count( $conflicts )
				);
				?>
			</h2>
			<button class="su-btn su-btn-secondary su-btn-sm" data-action="scan-conflicts">
				<?php esc_html_e( 'Re-Scan', 'safeupdate' ); ?>
			</button>
		</div>
		<div class="su-card-body" style="padding:0;">
			<div class="su-table-wrap">
				<table class="su-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Type', 'safeupdate' ); ?></th>
							<th><?php esc_html_e( 'Severity', 'safeupdate' ); ?></th>
							<th><?php esc_html_e( 'Plugins Involved', 'safeupdate' ); ?></th>
							<th><?php esc_html_e( 'Description', 'safeupdate' ); ?></th>
							<th><?php esc_html_e( 'Detected', 'safeupdate' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $conflicts as $conflict ) : ?>
							<?php
							$sev       = $conflict['severity'] ?? 'low';
							$sev_class = [
								'critical' => 'su-badge-critical',
								'high'     => 'su-badge-error',
								'medium'   => 'su-badge-warning',
								'low'      => 'su-badge-neutral',
							][ $sev ] ?? 'su-badge-neutral';
							$row_class = 'su-conflict-row su-conflict-' . esc_attr( $sev );
							$type_label = $conflict_map[ $conflict['conflict_type'] ?? '' ] ?? ucfirst( str_replace( '_', ' ', $conflict['conflict_type'] ?? '' ) );
							?>
							<tr class="<?php echo esc_attr( $row_class ); ?>">
								<td class="su-text-small su-text-mono"><?php echo esc_html( $type_label ); ?></td>
								<td><span class="su-badge <?php echo esc_attr( $sev_class ); ?>"><?php echo esc_html( ucfirst( $sev ) ); ?></span></td>
								<td>
									<?php if ( ! empty( $conflict['plugin_a'] ) ) : ?>
										<code class="su-code"><?php echo esc_html( $conflict['plugin_a'] ); ?></code>
									<?php endif; ?>
									<?php if ( ! empty( $conflict['plugin_b'] ) ) : ?>
										<br><code class="su-code"><?php echo esc_html( $conflict['plugin_b'] ); ?></code>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $conflict['description'] ?? '' ); ?></td>
								<td class="su-text-muted su-text-small">
									<?php echo esc_html( date_i18n( 'M j, g:ia', strtotime( $conflict['detected_at'] ?? '' ) ) ); ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
	</div>
<?php endif; ?>
