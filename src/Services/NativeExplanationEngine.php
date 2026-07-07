<?php
/**
 * Native Explanation Engine — deterministic, offline, zero-dependency analysis.
 *
 * @package SafeUpdateAI\Services
 */

declare(strict_types=1);

namespace SafeUpdateAI\Services;

use SafeUpdateAI\Conflicts\RuleBasedAnalyzer;
use SafeUpdateAI\Logs\LogManager;

/**
 * Deterministic explanation system. No AI. No internet. No guessing.
 *
 * Produces structured analysis from rule-based conflict detection,
 * update telemetry, and failure patterns.
 */
class NativeExplanationEngine {

	/**
	 * Rule-based analyzer.
	 *
	 * @var RuleBasedAnalyzer
	 */
	private RuleBasedAnalyzer $analyzer;

	/**
	 * Log manager.
	 *
	 * @var LogManager
	 */
	private LogManager $log;

	/**
	 * Constructor.
	 *
	 * @param RuleBasedAnalyzer $analyzer Rule-based analyzer.
	 * @param LogManager        $log      Log manager.
	 */
	public function __construct( RuleBasedAnalyzer $analyzer, LogManager $log ) {
		$this->analyzer = $analyzer;
		$this->log      = $log;
	}

	/**
	 * Generate a deterministic explanation for a conflict.
	 *
	 * @param array<string,mixed> $conflict_data Conflict detection data.
	 *
	 * @return array<string,mixed>
	 */
	public function explainConflict( array $conflict_data ): array {
		$type        = $conflict_data['conflict_type'] ?? 'unknown';
		$severity    = $conflict_data['severity'] ?? 'medium';
		$plugin_a    = $conflict_data['plugin_a'] ?? null;
		$plugin_b    = $conflict_data['plugin_b'] ?? null;
		$description = $conflict_data['description'] ?? '';

		$explanation = $description;
		$root_cause  = $this->identifyRootCause( $type, $plugin_a, $plugin_b );
		$impact      = $this->assessImpact( $type, $severity );
		$steps       = $this->generateResolutionSteps( $type, $plugin_a, $plugin_b );

		return [
			'type'               => $type,
			'severity'           => $severity,
			'explanation'        => $explanation,
			'root_cause'         => $root_cause,
			'impact'             => $impact,
			'resolution_steps'   => $steps,
			'source'             => 'native_analysis',
			'confidence'         => 'deterministic',
		];
	}

	/**
	 * Generate a deterministic explanation for an update failure.
	 *
	 * @param array<string,mixed> $failure_data Failure data.
	 *
	 * @return array<string,mixed>
	 */
	public function explainUpdateFailure( array $failure_data ): array {
		$plugin       = $failure_data['entity_slug'] ?? 'unknown';
		$error        = $failure_data['error_message'] ?? '';
		$version_from = $failure_data['version_before'] ?? 'unknown';
		$version_to   = $failure_data['version_after'] ?? 'unknown';

		$root_cause = $this->classifyUpdateError( $error );
		$impact     = "Plugin {$plugin} may be at version {$version_from} or in a broken state. Site may have reduced functionality.";
		$steps      = $this->getUpdateFailureSteps( $root_cause, $plugin );

		return [
			'plugin'           => $plugin,
			'version_from'     => $version_from,
			'version_to'       => $version_to,
			'error_raw'        => $error,
			'root_cause'       => $root_cause['label'],
			'explanation'      => $root_cause['explanation'],
			'impact'           => $impact,
			'resolution_steps' => $steps,
			'source'           => 'native_analysis',
			'confidence'       => 'deterministic',
		];
	}

	/**
	 * Identify the root cause of a conflict based on type and plugins.
	 *
	 * @param string      $type     Conflict type.
	 * @param string|null $plugin_a Plugin A.
	 * @param string|null $plugin_b Plugin B.
	 *
	 * @return string
	 */
	private function identifyRootCause( string $type, ?string $plugin_a, ?string $plugin_b ): string {
		return match ( $type ) {
			'hook_conflict'            => "Both plugins register on the same WordPress action/filter hook at the same priority, causing unpredictable execution order.",
			'js_asset_conflict'        => "Multiple plugins are registering JavaScript under the same handle name, causing one to override the other.",
			'duplicate_library'        => "The same JavaScript or CSS library is being loaded multiple times by different plugins, wasting bandwidth and potentially causing version conflicts.",
			'memory_risk'              => "PHP memory usage is approaching the server limit. Adding or updating plugins may cause out-of-memory fatal errors.",
			'woocommerce_compatibility' => "One of the active plugins may interfere with WooCommerce's hooks or caching behavior.",
			'elementor_compatibility'   => "Both page builder plugins attempt to control the frontend rendering pipeline, causing script conflicts.",
			'abandoned_plugin'          => "This plugin has not received updates in over 2 years, indicating it may be abandoned and potentially incompatible with current WordPress.",
			'php_incompatibility'       => "The plugin requires a newer PHP version than what is currently running on this server.",
			'known_conflict'            => "A documented incompatibility exists between {$plugin_a} and {$plugin_b} based on public reports and plugin documentation.",
			default                     => "A conflict was detected involving {$plugin_a}" . ( $plugin_b ? " and {$plugin_b}" : '' ) . ".",
		};
	}

	/**
	 * Assess the real-world impact of a conflict.
	 *
	 * @param string $type     Conflict type.
	 * @param string $severity Severity level.
	 *
	 * @return string
	 */
	private function assessImpact( string $type, string $severity ): string {
		return match ( $type ) {
			'memory_risk'              => 'Critical: Site may display fatal error pages (white screen of death) during peak traffic or when adding new plugins.',
			'php_incompatibility'      => 'Critical: Plugin will produce PHP fatal errors causing white screen or broken admin pages.',
			'elementor_compatibility'  => 'High: Frontend page layouts built with the page builder may render incorrectly or the editor may malfunction.',
			'woocommerce_compatibility' => 'High: WooCommerce checkout, cart, or product pages may malfunction, causing lost sales.',
			'duplicate_library'        => 'Medium: Page load time increases, and JavaScript UI components may render incorrectly.',
			'hook_conflict'            => 'Medium: Features from one or both plugins may behave unexpectedly or silently fail.',
			'js_asset_conflict'        => 'Medium: JavaScript features in the admin or frontend may break.',
			'abandoned_plugin'         => 'Low-Medium: Plugin may stop working after future WordPress updates and poses a potential security risk.',
			default                    => match ( $severity ) {
				'critical' => 'Critical impact — site functionality may be severely degraded.',
				'high'     => 'High impact — significant features may be broken.',
				'medium'   => 'Medium impact — some features may not work correctly.',
				default    => 'Low impact — minor or cosmetic issues expected.',
			},
		};
	}

	/**
	 * Generate actionable resolution steps for a conflict.
	 *
	 * @param string      $type     Conflict type.
	 * @param string|null $plugin_a Plugin A slug.
	 * @param string|null $plugin_b Plugin B slug.
	 *
	 * @return array<string>
	 */
	private function generateResolutionSteps( string $type, ?string $plugin_a, ?string $plugin_b ): array {
		return match ( $type ) {
			'memory_risk' => [
				'Contact your hosting provider to increase the PHP memory limit (recommend 256MB minimum).',
				'Deactivate plugins you are not actively using.',
				'Check if any plugins have known memory leaks via their support forums.',
			],
			'php_incompatibility' => [
				'Upgrade PHP to the version required by the plugin (check plugin documentation).',
				'Contact your hosting provider for PHP upgrade assistance.',
				'Alternatively, find a compatible version of this plugin that supports your PHP version.',
			],
			'elementor_compatibility' => [
				'Use only one page builder plugin. Decide between the two and deactivate the other.',
				'Export your pages from one builder before deactivating it.',
				'If you must use both, test thoroughly on a staging site first.',
			],
			'woocommerce_compatibility' => [
				'Check the conflicting plugin\'s documentation for WooCommerce compatibility notes.',
				'Configure the caching plugin to exclude WooCommerce cart and checkout pages.',
				'Contact the plugin author to report the WooCommerce compatibility issue.',
			],
			'duplicate_library' => [
				'Identify which plugin is loading the duplicate library and configure it to not load its own copy.',
				'Check if a plugin has an option to "disable bundled assets" or "use WordPress bundled version".',
				'If neither plugin has this option, contact their support teams.',
			],
			'hook_conflict' => [
				'Review both plugins\' documentation for hook priority configuration options.',
				'If both plugins allow priority customization, adjust one to run at a different priority.',
				'Contact both plugin authors about the hook conflict.',
			],
			'abandoned_plugin' => [
				'Look for an actively maintained alternative plugin with similar functionality.',
				'Check if the plugin author has a fork or successor project.',
				'If you must keep it, test it thoroughly after every WordPress core update.',
			],
			default => [
				'Create a restore point before making changes.',
				'Deactivate one plugin at a time to identify which one causes the issue.',
				'Check both plugins\' support forums for known conflicts.',
				'Contact the plugin authors with your conflict report.',
			],
		};
	}

	/**
	 * Classify an update error by its message.
	 *
	 * @param string $error Error message.
	 *
	 * @return array{label: string, explanation: string}
	 */
	private function classifyUpdateError( string $error ): array {
		$error_lower = strtolower( $error );

		if ( str_contains( $error_lower, 'download failed' ) || str_contains( $error_lower, 'could not copy' ) ) {
			return [
				'label'       => 'Download or filesystem error',
				'explanation' => 'WordPress was unable to download or write the update files. This is typically a network connectivity issue or a filesystem permission problem.',
			];
		}

		if ( str_contains( $error_lower, 'permission' ) || str_contains( $error_lower, 'could not create directory' ) ) {
			return [
				'label'       => 'Filesystem permission error',
				'explanation' => 'The web server does not have write permission to the WordPress plugin directory. This requires hosting-level configuration.',
			];
		}

		if ( str_contains( $error_lower, 'memory' ) || str_contains( $error_lower, 'allowed memory' ) ) {
			return [
				'label'       => 'PHP memory exhausted',
				'explanation' => 'The update process exceeded the PHP memory limit. Increasing the limit in php.ini or wp-config.php will resolve this.',
			];
		}

		if ( str_contains( $error_lower, 'ssl' ) || str_contains( $error_lower, 'certificate' ) ) {
			return [
				'label'       => 'SSL/TLS connection error',
				'explanation' => 'WordPress could not establish a secure connection to the update server. This is usually an SSL certificate or server configuration issue.',
			];
		}

		if ( str_contains( $error_lower, 'no update available' ) ) {
			return [
				'label'       => 'No update available',
				'explanation' => 'WordPress reports that this plugin is already at the latest version.',
			];
		}

		return [
			'label'       => 'Unknown update error',
			'explanation' => 'An unexpected error occurred during the update process. Check the WordPress debug log for more details.',
		];
	}

	/**
	 * Get resolution steps for an update failure.
	 *
	 * @param array{label: string, explanation: string} $root_cause Root cause data.
	 * @param string                                    $plugin     Plugin slug.
	 *
	 * @return array<string>
	 */
	private function getUpdateFailureSteps( array $root_cause, string $plugin ): array {
		$label = $root_cause['label'];

		if ( str_contains( $label, 'permission' ) ) {
			return [
				'Contact your hosting provider about filesystem permission settings for WordPress.',
				'Check if your hosting uses FTP for updates (common on some shared hosts).',
				'Manually install the plugin update by downloading and uploading via FTP.',
			];
		}

		if ( str_contains( $label, 'memory' ) ) {
			return [
				'Add define(\'WP_MEMORY_LIMIT\', \'256M\'); to wp-config.php',
				'Ask your host to increase the PHP memory_limit.',
				'Deactivate unused plugins to free up memory before retrying the update.',
			];
		}

		if ( str_contains( $label, 'Download' ) ) {
			return [
				'Check your server\'s internet connectivity and firewall rules.',
				'Try the update again — this may be a temporary network issue.',
				'Download the plugin ZIP from WordPress.org and install it manually.',
			];
		}

		return [
			"Use the rollback feature to restore your site to the state before attempting this update.",
			"Check your WordPress debug log (wp-content/debug.log) for detailed error information.",
			"Try updating {$plugin} again after clearing the WordPress object cache.",
			"If the issue persists, manually download and install the plugin from WordPress.org.",
		];
	}
}
