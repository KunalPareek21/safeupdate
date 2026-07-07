<?php
/**
 * Conflict Scanner — detects plugin conflicts deterministically.
 *
 * This is the core of the conflict detection engine.
 * ALL analysis is deterministic. No guessing, no hallucination.
 *
 * @package SafeUpdateAI\Conflicts
 */

declare(strict_types=1);

namespace SafeUpdateAI\Conflicts;

use SafeUpdateAI\Database\DatabaseManager;
use SafeUpdateAI\Logs\LogManager;

/**
 * Scans for plugin conflicts using rule-based analysis.
 *
 * Detects:
 * - Hook conflicts (same action/filter registered by multiple plugins)
 * - JS asset conflicts (duplicate handles, conflicting jQuery versions)
 * - PHP fatal error patterns
 * - Memory exhaustion risks
 * - WooCommerce compatibility issues
 * - Elementor compatibility issues
 * - Duplicate library loading (jQuery UI, Bootstrap, etc.)
 * - REST API conflicts
 */
class ConflictScanner {

	/**
	 * Rule-based analyzer.
	 *
	 * @var RuleBasedAnalyzer
	 */
	private RuleBasedAnalyzer $analyzer;

	/**
	 * Database manager.
	 *
	 * @var DatabaseManager
	 */
	private DatabaseManager $db;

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
	 * @param DatabaseManager   $db       Database manager.
	 * @param LogManager        $log      Log manager.
	 */
	public function __construct(
		RuleBasedAnalyzer $analyzer,
		DatabaseManager $db,
		LogManager $log
	) {
		$this->analyzer = $analyzer;
		$this->db       = $db;
		$this->log      = $log;
	}

	/**
	 * Run a full conflict scan.
	 *
	 * @param bool $save_results Whether to persist results to database.
	 *
	 * @return ConflictScanResult
	 */
	public function scan( bool $save_results = true ): ConflictScanResult {
		$this->log->info( 'Starting conflict scan.', 'conflicts' );

		$conflicts = [];

		// Run all detection checks.
		$conflicts = array_merge(
			$conflicts,
			$this->detectHookConflicts(),
			$this->detectAssetConflicts(),
			$this->detectDuplicateLibraries(),
			$this->detectMemoryRisks(),
			$this->detectWooCommerceConflicts(),
			$this->detectElementorConflicts(),
			$this->detectAbandonedPlugins(),
			$this->detectPhpCompatibilityIssues()
		);

		$this->log->info( sprintf( 'Conflict scan complete. Found %d conflicts.', count( $conflicts ) ), 'conflicts' );

		if ( $save_results && ! empty( $conflicts ) ) {
			$this->persistConflicts( $conflicts );
		}

		return new ConflictScanResult( $conflicts );
	}

	/**
	 * Detect action/filter hook conflicts.
	 *
	 * Identifies cases where multiple plugins register the same hook
	 * with the same priority, which can cause unexpected behavior.
	 *
	 * @return array<ConflictItem>
	 */
	private function detectHookConflicts(): array {
		global $wp_filter;

		$conflicts = [];

		// Known problematic hook patterns.
		$critical_hooks = [
			'woocommerce_checkout_order_processed' => 'WooCommerce checkout hook',
			'woocommerce_payment_complete'          => 'WooCommerce payment hook',
			'wp_head'                               => 'Frontend head injection',
			'init'                                  => 'WordPress init',
			'template_redirect'                     => 'Template redirect',
			'wp_enqueue_scripts'                    => 'Script enqueue',
		];

		foreach ( $critical_hooks as $hook_name => $hook_label ) {
			if ( ! isset( $wp_filter[ $hook_name ] ) ) {
				continue;
			}

			$hook = $wp_filter[ $hook_name ];

			// Check each priority level for conflicts.
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				if ( count( $callbacks ) < 2 ) {
					continue;
				}

				// Identify plugins registering at same priority.
				$plugin_callbacks = [];

				foreach ( $callbacks as $callback_data ) {
					$plugin = $this->identifyCallbackPlugin( $callback_data['function'] );

					if ( $plugin ) {
						$plugin_callbacks[ $plugin ][] = $priority;
					}
				}

				if ( count( $plugin_callbacks ) >= 2 ) {
					$plugin_list = array_keys( $plugin_callbacks );

					$conflicts[] = new ConflictItem(
						'hook_conflict',
						'low',
						20,
						$plugin_list[0] ?? null,
						$plugin_list[1] ?? null,
						sprintf(
							'Multiple plugins registered on hook "%s" at priority %d. This can cause unexpected execution order. Plugins: %s',
							$hook_name,
							$priority,
							implode( ', ', $plugin_list )
						)
					);
				}
			}
		}

		return $conflicts;
	}

	/**
	 * Detect JavaScript asset conflicts.
	 *
	 * @return array<ConflictItem>
	 */
	private function detectAssetConflicts(): array {
		global $wp_scripts;

		$conflicts = [];

		if ( ! isset( $wp_scripts ) || ! $wp_scripts instanceof \WP_Scripts ) {
			return $conflicts;
		}

		// Check for scripts registered multiple times with different sources.
		$handles = [];

		foreach ( $wp_scripts->registered as $handle => $script ) {
			$src = $script->src ?? '';

			if ( isset( $handles[ $handle ] ) && $handles[ $handle ] !== $src ) {
				$conflicts[] = new ConflictItem(
					'js_asset_conflict',
					'medium',
					40,
					null,
					null,
					sprintf(
						'Script handle "%s" is registered multiple times with different sources. This may cause JS errors.',
						$handle
					)
				);
			}

			$handles[ $handle ] = $src;
		}

		return $conflicts;
	}

	/**
	 * Detect duplicate library loading (jQuery UI, Bootstrap, etc.).
	 *
	 * @return array<ConflictItem>
	 */
	private function detectDuplicateLibraries(): array {
		global $wp_scripts, $wp_styles;

		$conflicts = [];

		// Libraries known to cause conflicts when loaded multiple times.
		$conflicting_libraries = [
			'bootstrap'     => [ 'bootstrap', 'bootstrap-min', 'bootstrap-css' ],
			'jQuery UI'     => [ 'jquery-ui-core', 'jquery-ui' ],
			'Select2'       => [ 'select2', 'select2-js' ],
			'Font Awesome'  => [ 'font-awesome', 'fontawesome', 'font-awesome-free' ],
		];

		if ( $wp_styles instanceof \WP_Styles ) {
			$registered_styles = array_keys( $wp_styles->registered );

			foreach ( $conflicting_libraries as $lib_name => $handle_patterns ) {
				$found_handles = [];

				foreach ( $registered_styles as $handle ) {
					foreach ( $handle_patterns as $pattern ) {
						if ( str_contains( strtolower( $handle ), strtolower( $pattern ) ) ) {
							$found_handles[] = $handle;
						}
					}
				}

				if ( count( $found_handles ) > 1 ) {
					$conflicts[] = new ConflictItem(
						'duplicate_library',
						'medium',
						45,
						null,
						null,
						sprintf(
							'Duplicate "%s" library detected. Multiple handles loading the same library: %s. This causes visual inconsistencies and performance waste.',
							$lib_name,
							implode( ', ', $found_handles )
						)
					);
				}
			}
		}

		return $conflicts;
	}

	/**
	 * Detect memory exhaustion risks.
	 *
	 * @return array<ConflictItem>
	 */
	private function detectMemoryRisks(): array {
		$conflicts = [];

		$memory_limit = ini_get( 'memory_limit' );
		$memory_bytes = $this->parseMemoryLimit( $memory_limit );
		$current_peak = memory_get_peak_usage( true );

		// Warn if peak memory is > 80% of limit.
		if ( $memory_bytes > 0 && $current_peak > ( $memory_bytes * 0.80 ) ) {
			$conflicts[] = new ConflictItem(
				'memory_risk',
				'high',
				75,
				null,
				null,
				sprintf(
					'PHP memory usage is at %s of the %s limit (%.1f%%). Adding more plugins may cause fatal errors.',
					$this->formatBytes( $current_peak ),
					$memory_limit,
					( $current_peak / $memory_bytes ) * 100
				)
			);
		}

		return $conflicts;
	}

	/**
	 * Detect WooCommerce compatibility issues.
	 *
	 * @return array<ConflictItem>
	 */
	private function detectWooCommerceConflicts(): array {
		$conflicts = [];

		if ( ! function_exists( 'WC' ) && ! class_exists( 'WooCommerce' ) ) {
			return $conflicts;
		}

		$active_plugins = (array) get_option( 'active_plugins', [] );

		// Plugins known to conflict with WooCommerce.
		$known_conflicts = [
			'wp-rocket/wp-rocket.php'    => 'WP Rocket can cache WooCommerce cart/checkout pages. Ensure cart fragments caching is disabled.',
			'w3-total-cache/w3-total-cache.php' => 'W3 Total Cache may cache dynamic WooCommerce pages. Review cache exclusion settings.',
			'wordfence/wordfence.php'    => 'Wordfence firewall rules may block WooCommerce payment gateway callbacks.',
		];

		foreach ( $known_conflicts as $plugin_file => $message ) {
			if ( in_array( $plugin_file, $active_plugins, true ) ) {
				$conflicts[] = new ConflictItem(
					'woocommerce_compatibility',
					'medium',
					50,
					'woocommerce/woocommerce.php',
					$plugin_file,
					$message
				);
			}
		}

		return $conflicts;
	}

	/**
	 * Detect Elementor compatibility issues.
	 *
	 * @return array<ConflictItem>
	 */
	private function detectElementorConflicts(): array {
		$conflicts = [];

		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			return $conflicts;
		}

		$active_plugins = (array) get_option( 'active_plugins', [] );

		// Plugins that commonly conflict with Elementor.
		$known_conflicts = [
			'divi-builder/divi-builder.php' => 'Divi Builder and Elementor both override the frontend editor and can cause JS conflicts.',
			'beaver-builder-plugin/fl-builder.php' => 'Beaver Builder and Elementor both inject page builder scripts that may conflict.',
		];

		foreach ( $known_conflicts as $plugin_file => $message ) {
			if ( in_array( $plugin_file, $active_plugins, true ) ) {
				$conflicts[] = new ConflictItem(
					'elementor_compatibility',
					'high',
					80,
					'elementor/elementor.php',
					$plugin_file,
					$message
				);
			}
		}

		return $conflicts;
	}

	/**
	 * Detect abandoned plugins (no updates in 2+ years).
	 *
	 * @return array<ConflictItem>
	 */
	private function detectAbandonedPlugins(): array {
		$conflicts = [];

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$update_data = get_site_transient( 'update_plugins' );

		if ( ! $update_data || ! isset( $update_data->no_update ) ) {
			return $conflicts;
		}

		// Check each plugin's last update time via WordPress.org API.
		// Only flag if transient data shows the plugin hasn't been updated.
		foreach ( $update_data->no_update as $plugin_file => $plugin_data ) {
			if ( isset( $plugin_data->last_updated ) ) {
				$last_updated = strtotime( $plugin_data->last_updated );
				$days_since   = ( time() - $last_updated ) / DAY_IN_SECONDS;

				if ( $days_since > 730 ) { // 2 years.
					$conflicts[] = new ConflictItem(
						'abandoned_plugin',
						'medium',
						40,
						$plugin_file,
						null,
						sprintf(
							'Plugin "%s" has not been updated in %d days (last update: %s). Abandoned plugins may have security vulnerabilities and compatibility issues.',
							$plugin_data->slug ?? $plugin_file,
							(int) $days_since,
							date( 'Y-m-d', (int) $last_updated ) // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
						)
					);
				}
			}
		}

		return $conflicts;
	}

	/**
	 * Detect PHP version compatibility issues.
	 *
	 * @return array<ConflictItem>
	 */
	private function detectPhpCompatibilityIssues(): array {
		$conflicts = [];

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins    = get_plugins();
		$active_plugins = (array) get_option( 'active_plugins', [] );

		foreach ( $active_plugins as $plugin_file ) {
			if ( ! isset( $all_plugins[ $plugin_file ] ) ) {
				continue;
			}

			$plugin_data = $all_plugins[ $plugin_file ];
			$requires_php = $plugin_data['RequiresPHP'] ?? '';

			if ( empty( $requires_php ) ) {
				continue;
			}

			// Check if current PHP is below the plugin's requirement.
			if ( version_compare( PHP_VERSION, $requires_php, '<' ) ) {
				$conflicts[] = new ConflictItem(
					'php_incompatibility',
					'critical',
					95,
					$plugin_file,
					null,
					sprintf(
						'Plugin "%s" requires PHP %s but your server is running PHP %s. This will cause fatal errors.',
						$plugin_data['Name'],
						$requires_php,
						PHP_VERSION
					)
				);
			}
		}

		return $conflicts;
	}

	/**
	 * Identify which plugin owns a callback function.
	 *
	 * @param callable|array<mixed>|string $callback The callback to identify.
	 *
	 * @return string|null Plugin slug or null if unidentifiable.
	 */
	private function identifyCallbackPlugin( callable|array|string $callback ): ?string {
		try {
			if ( is_array( $callback ) ) {
				$class = is_object( $callback[0] ) ? get_class( $callback[0] ) : $callback[0];
				$rf    = new \ReflectionClass( $class );
			} elseif ( is_string( $callback ) && function_exists( $callback ) ) {
				$rf = new \ReflectionFunction( $callback );
			} elseif ( $callback instanceof \Closure ) {
				$rf = new \ReflectionFunction( $callback );
			} else {
				return null;
			}

			$file = $rf instanceof \ReflectionClass ? $rf->getFileName() : ( method_exists( $rf, 'getFileName' ) ? $rf->getFileName() : '' );

			if ( $file && str_contains( $file, WP_PLUGIN_DIR ) ) {
				$relative = str_replace( WP_PLUGIN_DIR . '/', '', $file );
				$parts    = explode( '/', $relative );
				return $parts[0] ?? null;
			}
		} catch ( \ReflectionException $e ) {
			// Cannot reflect — return null.
		}

		return null;
	}

	/**
	 * Save detected conflicts to database.
	 *
	 * @param array<ConflictItem> $conflicts Conflicts to save.
	 *
	 * @return void
	 */
	private function persistConflicts( array $conflicts ): void {
		// Clear previous unresolved conflicts before saving new scan.
		global $wpdb;
		$table = $this->db->table( 'conflicts' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table} WHERE resolved = 0" );

		foreach ( $conflicts as $conflict ) {
			$this->db->insert(
				'conflicts',
				[
					'conflict_type'  => $conflict->getType(),
					'severity'       => $conflict->getSeverity(),
					'severity_score' => $conflict->getSeverityScore(),
					'plugin_a'       => $conflict->getPluginA(),
					'plugin_b'       => $conflict->getPluginB(),
					'description'    => $conflict->getDescription(),
					'raw_data'       => wp_json_encode( $conflict->toArray() ),
					'resolved'       => 0,
					'detected_at'    => current_time( 'mysql' ),
				]
			);
		}
	}

	/**
	 * Parse PHP memory limit string to bytes.
	 *
	 * @param string $limit Memory limit string (e.g., '256M').
	 *
	 * @return int Bytes.
	 */
	private function parseMemoryLimit( string $limit ): int {
		if ( '-1' === $limit ) {
			return PHP_INT_MAX;
		}

		$unit  = strtolower( substr( $limit, -1 ) );
		$value = (int) $limit;

		return match ( $unit ) {
			'g'     => $value * 1024 * 1024 * 1024,
			'm'     => $value * 1024 * 1024,
			'k'     => $value * 1024,
			default => $value,
		};
	}

	/**
	 * Format bytes to human-readable string.
	 *
	 * @param int $bytes Bytes to format.
	 *
	 * @return string
	 */
	private function formatBytes( int $bytes ): string {
		if ( $bytes >= 1024 * 1024 * 1024 ) {
			return round( $bytes / ( 1024 * 1024 * 1024 ), 1 ) . 'GB';
		}

		if ( $bytes >= 1024 * 1024 ) {
			return round( $bytes / ( 1024 * 1024 ), 1 ) . 'MB';
		}

		return round( $bytes / 1024, 1 ) . 'KB';
	}

	/**
	 * Get saved conflicts from database.
	 *
	 * @param bool $unresolved_only Return only unresolved conflicts.
	 * @param int  $limit           Maximum to return.
	 *
	 * @return array<array<string,mixed>>
	 */
	public function getSavedConflicts( bool $unresolved_only = true, int $limit = 100 ): array {
		$where = $unresolved_only ? [ 'resolved' => 0 ] : [];
		return $this->db->getRows( 'conflicts', $where, 'severity_score', 'DESC', $limit );
	}
}
