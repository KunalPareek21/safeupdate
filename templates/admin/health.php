<?php
/**
 * Site Health Page Template
 *
 * Health scores, environment info, and recommendations.
 *
 * @package SafeUpdateAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$container = \SafeUpdateAI\Core\Plugin::getContainer();
$health    = $container->make( \SafeUpdateAI\Health\SiteHealthAnalyzer::class );
$data      = $health->analyze();
$history   = $health->getHistory( 10 );

$stability = (int) ( $data['stability_score'] ?? 85 );
$risk      = (int) ( $data['update_risk_score'] ?? 0 );
$trust     = (int) ( $data['plugin_trust_score'] ?? 90 );

$recommendations = $data['recommendations'] ?? [];
$issues          = $data['issues'] ?? [];
?>

<div class="su-page-header">
	<div>
		<h1><?php esc_html_e( 'Site Health', 'safeupdate' ); ?></h1>
		<p class="su-page-description"><?php esc_html_e( 'Stability, risk, and trust scores for your WordPress installation.', 'safeupdate' ); ?></p>
	</div>
</div>

<!-- Score Cards -->
<div class="su-grid su-grid-3 su-mb">
	<?php
	$score_cards = [
		[
			'score' => $stability,
			'title' => __( 'Stability Score', 'safeupdate' ),
			'desc'  => __( 'Overall site stability based on update history and conflict state.', 'safeupdate' ),
		],
		[
			'score' => max( 0, 100 - $risk ),
			'title' => __( 'Update Safety Score', 'safeupdate' ),
			'desc'  => __( 'Inverted update risk â€” higher is safer. Affected by pending updates and core versions.', 'safeupdate' ),
		],
		[
			'score' => $trust,
			'title' => __( 'Plugin Trust Score', 'safeupdate' ),
			'desc'  => __( 'Plugin ecosystem health. Affected by abandoned plugins and inactive plugins.', 'safeupdate' ),
		],
	];
	foreach ( $score_cards as $sc ) :
		$level = $sc['score'] >= 80 ? 'success' : ( $sc['score'] >= 60 ? 'warning' : 'error' );
	?>
		<div class="su-card">
			<div class="su-card-body" style="text-align:center; padding:24px;">
				<div class="su-score-ring" data-score-ring="<?php echo (int) $sc['score']; ?>" style="margin: 0 auto 12px;"></div>
				<div class="su-score-ring-label" style="font-size:14px; font-weight:600; color: #1d2327; margin-bottom:4px;">
					<?php echo esc_html( $sc['title'] ); ?>
				</div>
				<p class="su-text-muted su-text-small" style="margin:0; max-width:200px; margin: 0 auto;">
					<?php echo esc_html( $sc['desc'] ); ?>
				</p>
			</div>
		</div>
	<?php endforeach; ?>
</div>

<!-- Issues + Recommendations -->
<div class="su-grid su-grid-2 su-mb">

	<?php if ( ! empty( $issues ) ) : ?>
	<div class="su-card">
		<div class="su-card-header">
			<h2><?php esc_html_e( 'Issues Detected', 'safeupdate' ); ?></h2>
		</div>
		<div class="su-card-body" style="padding:0;">
			<ul style="list-style:none; margin:0; padding:0;">
				<?php foreach ( $issues as $issue ) : ?>
					<li style="padding: 10px 24px; border-bottom: 1px solid #e2e4e7; display:flex; gap:8px; align-items:flex-start;">
						<span style="color:#cc1818; flex-shrink:0;">âš </span>
						<span class="su-text-small"><?php echo esc_html( $issue ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</div>
	<?php else : ?>
	<div class="su-card">
		<div class="su-card-body">
			<div class="su-empty-state" style="padding: 24px;">
				<div class="su-empty-state-icon">âœ…</div>
				<div class="su-empty-state-title"><?php esc_html_e( 'No issues detected', 'safeupdate' ); ?></div>
			</div>
		</div>
	</div>
	<?php endif; ?>

	<div class="su-card">
		<div class="su-card-header">
			<h2><?php esc_html_e( 'Recommendations', 'safeupdate' ); ?></h2>
		</div>
		<div class="su-card-body" style="padding:0;">
			<?php if ( empty( $recommendations ) ) : ?>
				<div class="su-empty-state" style="padding: 24px;">
					<div class="su-empty-state-title"><?php esc_html_e( 'No recommendations at this time', 'safeupdate' ); ?></div>
				</div>
			<?php else : ?>
				<ul style="list-style:none; margin:0; padding:0;">
					<?php foreach ( $recommendations as $rec ) : ?>
						<li style="padding: 10px 24px; border-bottom: 1px solid #e2e4e7; display:flex; gap:8px; align-items:flex-start;">
							<span style="color:#2271b1; flex-shrink:0;">â†’</span>
							<span class="su-text-small"><?php echo esc_html( $rec ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>

</div>

<!-- Environment Info -->
<div class="su-card">
	<div class="su-card-header">
		<h2><?php esc_html_e( 'Environment Details', 'safeupdate' ); ?></h2>
	</div>
	<div class="su-card-body">
		<div style="display:grid; grid-template-columns: repeat(3, 1fr); gap:12px 32px;">
			<?php
			$env = [
				__( 'WordPress Version', 'safeupdate' ) => $data['wp_version'] ?? get_bloginfo( 'version' ),
				__( 'PHP Version', 'safeupdate' )       => $data['php_version'] ?? PHP_VERSION,
				__( 'MySQL Version', 'safeupdate' )     => $data['mysql_version'] ?? 'N/A',
				__( 'Memory Limit', 'safeupdate' )      => $data['memory_limit'] ?? ini_get( 'memory_limit' ),
				__( 'Max Execution Time', 'safeupdate' )=> ( $data['max_execution_time'] ?? ini_get( 'max_execution_time' ) ) . 's',
				__( 'Active Plugins', 'safeupdate' )    => count( get_option( 'active_plugins', [] ) ),
				__( 'Total Plugins', 'safeupdate' )     => count( get_plugins() ),
				__( 'Pending Updates', 'safeupdate' )   => $data['pending_updates_count'] ?? '0',
				__( 'Active Theme', 'safeupdate' )      => $data['active_theme'] ?? wp_get_theme()->get( 'Name' ),
			];
			foreach ( $env as $label => $value ) : ?>
				<div>
					<div class="su-text-muted su-text-small"><?php echo esc_html( $label ); ?></div>
					<div class="su-font-bold"><?php echo esc_html( (string) $value ); ?></div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</div>
