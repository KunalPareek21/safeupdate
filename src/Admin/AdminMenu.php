<?php
/**
 * Admin Menu â€” registers the SafeUpdate AI admin pages.
 *
 * PHP-native WordPress admin pages dispatching to PHP templates.
 * No React, no SPA, no build system required.
 *
 * @package SafeUpdateAI\Admin
 */

declare(strict_types=1);

namespace SafeUpdateAI\Admin;

use SafeUpdateAI\Security\CapabilityManager;

/**
 * Registers the plugin admin menu and sub-pages.
 *
 * Each sub-menu item maps to a specific PHP template in /templates/admin/.
 * Navigation is handled by WordPress admin page slugs (standard WP approach).
 */
class AdminMenu {

	/**
	 * Admin page slugs mapped to template filenames.
	 *
	 * @var array<string, string>
	 */
	private const PAGES = [
		'safeupdate'              => 'dashboard',
		'safeupdate-updates'      => 'updates',
		'safeupdate-restore'      => 'restore-points',
		'safeupdate-recovery'     => 'recovery',
		'safeupdate-conflicts'    => 'conflicts',
		'safeupdate-health'       => 'health',
		'safeupdate-logs'         => 'logs',
		'safeupdate-settings'  => 'ai-settings',
		'safeupdate-settings'     => 'settings',
	];

	/**
	 * Human-readable menu titles.
	 *
	 * @var array<string, string>
	 */
	private const TITLES = [
		'safeupdate'              => 'Dashboard',
		'safeupdate-updates'      => 'Safe Updates',
		'safeupdate-restore'      => 'Restore Points',
		'safeupdate-recovery'     => 'Recovery Center',
		'safeupdate-conflicts'    => 'Conflict Detection',
		'safeupdate-health'       => 'Site Health',
		'safeupdate-logs'         => 'Activity Logs',
		'safeupdate-settings'  => 'AI Settings',
		'safeupdate-settings'     => 'Settings',
	];

	/**
	 * Capability manager instance.
	 *
	 * @var CapabilityManager
	 */
	private CapabilityManager $capabilities;

	/**
	 * Constructor.
	 *
	 * @param CapabilityManager $capabilities Capability manager.
	 */
	public function __construct( CapabilityManager $capabilities ) {
		$this->capabilities = $capabilities;
	}

	/**
	 * Register the admin menu and all sub-pages.
	 *
	 * @return void
	 */
	public function register(): void {
		// Top-level menu entry.
		add_menu_page(
			__( 'SafeUpdate AI', 'safeupdate' ),
			__( 'SafeUpdate AI', 'safeupdate' ),
			CapabilityManager::CAP_VIEW,
			'safeupdate',
			[ $this, 'renderPage' ],
			$this->getMenuIcon(),
			75 // Between Appearance and Plugins.
		);

		// Sub-menu items â€” first is duplicate of top-level (WordPress convention).
		foreach ( self::PAGES as $slug => $template ) {
			$title = isset( self::TITLES[ $slug ] )
				? __( self::TITLES[ $slug ], 'safeupdate' )
				: '';

			add_submenu_page(
				'safeupdate',
				$title,
				$title,
				CapabilityManager::CAP_VIEW,
				$slug,
				[ $this, 'renderPage' ]
			);
		}
	}

	/**
	 * Dispatch the current admin page to the appropriate PHP template.
	 *
	 * Determines the active page slug, maps it to a template file,
	 * and includes the template wrapped in the shared layout.
	 *
	 * @return void
	 */
	public function renderPage(): void {
		if ( ! $this->capabilities->canView() ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'safeupdate' ) );
		}

		$current_page = isset( $_GET['page'] ) // phpcs:ignore WordPress.Security.NonceVerification
			? sanitize_key( $_GET['page'] )    // phpcs:ignore WordPress.Security.NonceVerification
			: 'safeupdate';

		$template_slug = self::PAGES[ $current_page ] ?? 'dashboard';
		$template_file = SAFEUPDATE_PLUGIN_DIR . 'templates/admin/' . $template_slug . '.php';

		if ( ! file_exists( $template_file ) ) {
			echo '<div class="wrap"><div class="notice notice-error"><p>';
			printf(
				/* translators: %s: template file path */
				esc_html__( 'SafeUpdate AI: Template not found: %s', 'safeupdate' ),
				esc_html( $template_file )
			);
			echo '</p></div></div>';
			return;
		}

		// Data available to all templates.
		$page_data = $this->getPageData( $template_slug );

		// Load the layout wrapper which includes the template.
		$layout_file = SAFEUPDATE_PLUGIN_DIR . 'templates/admin/layout.php';
		if ( file_exists( $layout_file ) ) {
			include $layout_file;
		} else {
			include $template_file;
		}
	}

	/**
	 * Prepare data for templates.
	 *
	 * @param string $page Template slug.
	 * @return array<string, mixed>
	 */
	private function getPageData( string $page ): array {
		$settings = (array) get_option( 'SAFEUPDATE_settings', [] );

		return [
			'page'        => $page,
			'settings'    => $settings,
			'api_url'     => rest_url( 'safeupdate/v1' ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'version'     => SAFEUPDATE_VERSION,
			'admin_url'   => admin_url( 'admin.php' ),
			'site_url'    => get_site_url(),
			'wp_version'  => get_bloginfo( 'version' ),
			'php_version' => PHP_VERSION,
			'ai_enabled'  => ! empty( $settings['ai_enabled'] ),
			'ai_provider' => $settings['ai_provider'] ?? '',
			'is_multisite'=> is_multisite(),
			'can_manage'  => $this->capabilities->canManage(),
			'can_update'  => $this->capabilities->canUpdate(),
			'can_view'    => $this->capabilities->canView(),
		];
	}

	/**
	 * Generate menu icon as base64-encoded SVG.
	 *
	 * Shield with checkmark â€” represents update safety.
	 *
	 * @return string Data URI.
	 */
	private function getMenuIcon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Get navigation links for the admin pages.
	 *
	 * Used by templates to build sub-navigation.
	 *
	 * @param string $current_page Current page slug.
	 * @return array<string, array{url: string, label: string, active: bool}>
	 */
	public static function getNavLinks( string $current_page ): array {
		$links = [];
		foreach ( self::PAGES as $slug => $template ) {
			$label = self::TITLES[ $slug ] ?? $template;
			$links[ $slug ] = [
				'url'    => admin_url( 'admin.php?page=' . $slug ),
				'label'  => __( $label, 'safeupdate' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
				'active' => $current_page === $slug,
			];
		}
		return $links;
	}
}
