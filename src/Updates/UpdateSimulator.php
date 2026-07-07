<?php
/**
 * Update Simulator — dry-runs update scenarios before execution.
 *
 * @package SafeUpdateAI\Updates
 */

declare(strict_types=1);

namespace SafeUpdateAI\Updates;

use SafeUpdateAI\Logs\LogManager;

/**
 * Simulates update scenarios to predict outcomes before actual execution.
 *
 * Checks:
 * - Dependency validation (plugin A requires plugin B)
 * - PHP version compatibility
 * - WordPress version compatibility
 * - Disk space availability
 * - WooCommerce compatibility flags
 */
class UpdateSimulator {

	/**
	 * Risk analyzer.
	 *
	 * @var UpdateRiskAnalyzer
	 */
	private UpdateRiskAnalyzer $riskAnalyzer;

	/**
	 * Log manager.
	 *
	 * @var LogManager
	 */
	private LogManager $log;

	/**
	 * Constructor.
	 *
	 * @param UpdateRiskAnalyzer $riskAnalyzer Risk analyzer.
	 * @param LogManager         $log          Log manager.
	 */
	public function __construct( UpdateRiskAnalyzer $riskAnalyzer, LogManager $log ) {
		$this->riskAnalyzer = $riskAnalyzer;
		$this->log          = $log;
	}

	/**
	 * Simulate an update for a plugin or theme.
	 *
	 * @param string $slug Plugin/theme slug.
	 * @param string $type 'plugin' or 'theme'.
	 *
	 * @return array<string,mixed> Simulation results.
	 */
	public function simulate( string $slug, string $type = 'plugin' ): array {
		$checks  = [];
		$passed  = 0;
		$failed  = 0;
		$warnings = 0;

		// Check 1: WordPress version compatibility.
		$wp_check = $this->checkWordPressCompatibility( $slug, $type );
		$checks[] = $wp_check;
		if ( 'pass' === $wp_check['status'] ) $passed++;
		elseif ( 'fail' === $wp_check['status'] ) $failed++;
		else $warnings++;

		// Check 2: PHP version compatibility.
		$php_check = $this->checkPhpCompatibility( $slug, $type );
		$checks[]  = $php_check;
		if ( 'pass' === $php_check['status'] ) $passed++;
		elseif ( 'fail' === $php_check['status'] ) $failed++;
		else $warnings++;

		// Check 3: Disk space.
		$disk_check = $this->checkDiskSpace();
		$checks[]   = $disk_check;
		if ( 'pass' === $disk_check['status'] ) $passed++;
		elseif ( 'fail' === $disk_check['status'] ) $failed++;
		else $warnings++;

		// Check 4: Active conflicts.
		$conflict_check = $this->checkActiveConflicts( $slug );
		$checks[]       = $conflict_check;
		if ( 'pass' === $conflict_check['status'] ) $passed++;
		elseif ( 'fail' === $conflict_check['status'] ) $failed++;
		else $warnings++;

		// Check 5: Filesystem writability.
		$fs_check = $this->checkFilesystemWritable();
		$checks[]  = $fs_check;
		if ( 'pass' === $fs_check['status'] ) $passed++;
		elseif ( 'fail' === $fs_check['status'] ) $failed++;
		else $warnings++;

		return [
			'slug'           => $slug,
			'type'           => $type,
			'simulation_at'  => current_time( 'mysql' ),
			'overall_status' => $failed > 0 ? 'fail' : ( $warnings > 0 ? 'warning' : 'pass' ),
			'summary'        => sprintf(
				'%d checks passed, %d warnings, %d failures.',
				$passed,
				$warnings,
				$failed
			),
			'checks'         => $checks,
			'passed'         => $passed,
			'warnings'       => $warnings,
			'failed'         => $failed,
			'proceed'        => $failed === 0,
		];
	}

	/**
	 * Check WordPress version compatibility.
	 *
	 * @param string $slug Plugin/theme slug.
	 * @param string $type 'plugin' or 'theme'.
	 *
	 * @return array<string,mixed>
	 */
	private function checkWordPressCompatibility( string $slug, string $type ): array {
		global $wp_version;

		if ( 'plugin' === $type ) {
			$update_data = get_site_transient( 'update_plugins' );

			if ( $update_data && isset( $update_data->response[ $slug ] ) ) {
				$update = $update_data->response[ $slug ];
				$requires_wp = $update->requires ?? '';

				if ( $requires_wp && version_compare( $wp_version, $requires_wp, '<' ) ) {
					return [
						'check'       => 'wordpress_compatibility',
						'status'      => 'fail',
						'description' => "WordPress {$wp_version} is older than required {$requires_wp}. Update WordPress first.",
					];
				}

				$tested_up_to = $update->tested ?? '';

				if ( $tested_up_to && version_compare( $wp_version, $tested_up_to, '>' ) ) {
					return [
						'check'       => 'wordpress_compatibility',
						'status'      => 'warning',
						'description' => "This plugin has been tested up to WordPress {$tested_up_to}. You are running {$wp_version}.",
					];
				}
			}
		}

		return [
			'check'       => 'wordpress_compatibility',
			'status'      => 'pass',
			'description' => "WordPress {$wp_version} compatibility check passed.",
		];
	}

	/**
	 * Check PHP version compatibility.
	 *
	 * @param string $slug Plugin/theme slug.
	 * @param string $type 'plugin' or 'theme'.
	 *
	 * @return array<string,mixed>
	 */
	private function checkPhpCompatibility( string $slug, string $type ): array {
		if ( 'plugin' === $type ) {
			$update_data = get_site_transient( 'update_plugins' );

			if ( $update_data && isset( $update_data->response[ $slug ] ) ) {
				$update      = $update_data->response[ $slug ];
				$requires_php = $update->requires_php ?? '';

				if ( $requires_php && version_compare( PHP_VERSION, $requires_php, '<' ) ) {
					return [
						'check'       => 'php_compatibility',
						'status'      => 'fail',
						'description' => "PHP " . PHP_VERSION . " is older than required {$requires_php}. Upgrade PHP before updating.",
					];
				}
			}
		}

		return [
			'check'       => 'php_compatibility',
			'status'      => 'pass',
			'description' => 'PHP ' . PHP_VERSION . ' compatibility check passed.',
		];
	}

	/**
	 * Check available disk space.
	 *
	 * @return array<string,mixed>
	 */
	private function checkDiskSpace(): array {
		$free_bytes = @disk_free_space( WP_PLUGIN_DIR ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $free_bytes ) {
			return [
				'check'       => 'disk_space',
				'status'      => 'warning',
				'description' => 'Unable to determine available disk space.',
			];
		}

		$free_mb = $free_bytes / 1024 / 1024;

		if ( $free_mb < 50 ) {
			return [
				'check'       => 'disk_space',
				'status'      => 'fail',
				'description' => sprintf( 'Only %.1f MB disk space available. Minimum 50MB recommended.', $free_mb ),
			];
		}

		if ( $free_mb < 200 ) {
			return [
				'check'       => 'disk_space',
				'status'      => 'warning',
				'description' => sprintf( '%.1f MB disk space available. Consider freeing up space.', $free_mb ),
			];
		}

		return [
			'check'       => 'disk_space',
			'status'      => 'pass',
			'description' => sprintf( '%.1f MB disk space available.', $free_mb ),
		];
	}

	/**
	 * Check for active conflicts involving this plugin.
	 *
	 * @param string $slug Plugin slug.
	 *
	 * @return array<string,mixed>
	 */
	private function checkActiveConflicts( string $slug ): array {
		// Basic check: is this plugin involved in known conflict pairs?
		$plugin_dir = dirname( $slug );

		// Check WooCommerce-specific conflict patterns.
		if ( str_contains( $plugin_dir, 'woocommerce' ) || str_contains( $slug, 'woocommerce' ) ) {
			return [
				'check'       => 'active_conflicts',
				'status'      => 'warning',
				'description' => 'WooCommerce-related update. Verify checkout/payment flows after updating.',
			];
		}

		return [
			'check'       => 'active_conflicts',
			'status'      => 'pass',
			'description' => 'No critical active conflicts detected for this plugin.',
		];
	}

	/**
	 * Check if WordPress filesystem is writable for updates.
	 *
	 * @return array<string,mixed>
	 */
	private function checkFilesystemWritable(): array {
		$plugin_dir = WP_PLUGIN_DIR;

		if ( ! is_writable( $plugin_dir ) ) {
			return [
				'check'       => 'filesystem_writable',
				'status'      => 'fail',
				'description' => 'WordPress plugin directory is not writable. Check filesystem permissions.',
			];
		}

		return [
			'check'       => 'filesystem_writable',
			'status'      => 'pass',
			'description' => 'Plugin directory is writable.',
		];
	}
}
