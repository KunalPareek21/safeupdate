<?php
/**
 * Admin Layout Wrapper
 *
 * Shared header/navigation/footer for all SafeUpdate AI admin pages.
 * Variables available: $page_data, $template_file, $template_slug
 *
 * @package SafeUpdateAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Extract page_data for convenient access in templates.
$pd           = $page_data ?? [];
$current_page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'safeupdate'; // phpcs:ignore WordPress.Security.NonceVerification
$nav_links    = \SafeUpdateAI\Admin\AdminMenu::getNavLinks( $current_page );

// Check if site is in safe mode.
$safe_mode_active = (bool) get_option( 'SAFEUPDATE_recovery_mode', false );
?>
<div class="wrap safeupdate-wrap">

	<?php if ( $safe_mode_active ) : ?>
	<div class="su-safe-mode-banner">
		<span style="font-size:22px;">ðŸ›¡</span>
		<div>
			<strong><?php esc_html_e( 'Safe Mode Active', 'safeupdate' ); ?></strong>
			<?php
			$isolated = get_option( 'SAFEUPDATE_isolated_plugin', '' );
			if ( $isolated ) {
				printf(
					/* translators: %s: plugin slug */
					esc_html__( ' â€” Plugin "%s" has been temporarily deactivated.', 'safeupdate' ),
					esc_html( $isolated )
				);
			}
			?>
			<?php
			$recovery_url = add_query_arg(
				[
					'safeupdate_recovery'  => '1',
					'safeupdate_action'    => 'exit_safe_mode',
					'_wpnonce'             => wp_create_nonce( 'safeupdate_recovery' ),
				],
				admin_url( 'admin.php' )
			);
			?>
			<a href="<?php echo esc_url( $recovery_url ); ?>" class="su-btn su-btn-sm su-btn-secondary" style="margin-left:16px;">
				<?php esc_html_e( 'Exit Safe Mode', 'safeupdate' ); ?>
			</a>
		</div>
	</div>
	<?php endif; ?>

	<!-- Plugin navigation -->
	<nav class="su-admin-nav" style="margin-bottom: 16px; border-bottom: 1px solid #e2e4e7; padding-bottom: 0;">
		<ul style="list-style:none; margin:0; padding:0; display:flex; gap:0; flex-wrap:wrap;">
			<?php foreach ( $nav_links as $slug => $link ) : ?>
				<li style="margin:0;">
					<a href="<?php echo esc_url( $link['url'] ); ?>"
					   style="display:inline-block; padding:8px 14px; font-size:13px; font-weight:<?php echo $link['active'] ? '600' : '400'; ?>; color:<?php echo $link['active'] ? '#2271b1' : '#50575e'; ?>; text-decoration:none; border-bottom: 3px solid <?php echo $link['active'] ? '#2271b1' : 'transparent'; ?>; transition:color .15s, border-color .15s;"
					   <?php echo $link['active'] ? 'aria-current="page"' : ''; ?>>
						<?php echo esc_html( $link['label'] ); ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</nav>

	<!-- Page content from template -->
	<?php include $template_file; ?>

</div><!-- .safeupdate-wrap -->
