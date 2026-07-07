<?php
/**
 * Asset Enqueuer â€” loads CSS and vanilla JS on SafeUpdate AI admin pages.
 *
 * PHP-native asset loading. No Vite manifest, no build system, no ES modules.
 * Plain WordPress wp_enqueue_style() and wp_enqueue_script().
 *
 * @package SafeUpdateAI\Admin
 */

declare(strict_types=1);

namespace SafeUpdateAI\Admin;

/**
 * Handles WordPress script/style enqueuing for the PHP-native admin dashboard.
 *
 * Loads:
 * - assets/css/admin.css   â€” all admin UI styles
 * - assets/js/admin.js     â€” vanilla JS interactions
 *
 * Passes non-sensitive config to window.safeupdateAI via wp_localize_script().
 * API keys and secrets are NEVER included.
 */
class AssetEnqueuer {

	/**
	 * Script/style handle prefix (prevents conflicts with other plugins).
	 *
	 * @var string
	 */
	private const HANDLE = 'safeupdate-admin';

	/**
	 * Enqueue assets on SafeUpdate AI admin pages only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( ! $this->isSafeUpdatePage( $hook_suffix ) ) {
			return;
		}

		$this->enqueueStyles();
		$this->enqueueScripts();
		$this->localizeData();
	}

	/**
	 * Check if the current page belongs to SafeUpdate AI.
	 *
	 * @param string $hook_suffix Admin page hook suffix.
	 * @return bool
	 */
	private function isSafeUpdatePage( string $hook_suffix ): bool {
		return str_contains( $hook_suffix, 'safeupdate' )
			|| str_contains( $hook_suffix, 'safeupdate_ai' );
	}

	/**
	 * Register and enqueue the admin stylesheet.
	 *
	 * @return void
	 */
	private function enqueueStyles(): void {
		$css_file = SAFEUPDATE_ASSETS_DIR . 'css/admin.css';
		$css_url  = SAFEUPDATE_ASSETS_URL . 'css/admin.css';

		// Use file mtime as version to bust cache on changes.
		$version = file_exists( $css_file )
			? (string) filemtime( $css_file )
			: SAFEUPDATE_VERSION;

		wp_enqueue_style(
			self::HANDLE . '-style',
			$css_url,
			[], // No dependencies â€” standalone stylesheet.
			$version
		);
	}

	/**
	 * Register and enqueue the admin JavaScript.
	 *
	 * @return void
	 */
	private function enqueueScripts(): void {
		$js_file = SAFEUPDATE_ASSETS_DIR . 'js/admin.js';
		$js_url  = SAFEUPDATE_ASSETS_URL . 'js/admin.js';

		$version = file_exists( $js_file )
			? (string) filemtime( $js_file )
			: SAFEUPDATE_VERSION;

		wp_enqueue_script(
			self::HANDLE . '-script',
			$js_url,
			[], // No dependencies â€” pure vanilla JS.
			$version,
			true // Load in footer.
		);
	}

	/**
	 * Pass WordPress data to JS via window.safeupdateAI.
	 *
	 * Only safe, non-sensitive data is included here.
	 * API keys and secrets are NEVER passed to the frontend.
	 *
	 * @return void
	 */
	private function localizeData(): void {
		$settings = (array) get_option( 'SAFEUPDATE_settings', [] );

		$data = [
			'apiUrl'     => rest_url( 'safeupdate/v1' ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'version'    => SAFEUPDATE_VERSION,
			'adminUrl'   => admin_url( 'admin.php?page=safeupdate' ),
			'siteUrl'    => get_site_url(),
			'isMultisite'=> is_multisite(),
			'wpVersion'  => get_bloginfo( 'version' ),
			'phpVersion' => PHP_VERSION,
			'aiEnabled'  => ! empty( $settings['ai_enabled'] ),
			'aiProvider' => $settings['ai_provider'] ?? '',
			'locale'     => get_user_locale(),
			'capabilities' => [
				'manage' => current_user_can( 'manage_options' ),
				'update' => current_user_can( 'update_plugins' ),
				'view'   => current_user_can( 'install_plugins' ),
			],
		];

		wp_localize_script(
			self::HANDLE . '-script',
			'safeupdateAI',
			$data
		);
	}
}
