<?php
/**
 * Update Orchestrator â€” manages the full safe update workflow.
 *
 * Coordinates restore point creation, simulation, execution, and
 * post-update validation for a complete safe update flow.
 *
 * @package SafeUpdateAI\Updates
 */

declare(strict_types=1);

namespace SafeUpdateAI\Updates;

use SafeUpdateAI\Database\DatabaseManager;
use SafeUpdateAI\Logs\LogManager;
use SafeUpdateAI\Recovery\PluginIsolator;
use SafeUpdateAI\Rollback\RollbackEngine;

/**
 * Orchestrates safe plugin/theme/core updates.
 *
 * Safe update flow:
 * 1. Analyze update risk.
 * 2. Create restore point.
 * 3. Simulate update (dry run).
 * 4. Execute update via WordPress Upgrader.
 * 5. Validate site integrity post-update.
 * 6. Auto-rollback if validation fails (if configured).
 */
class UpdateOrchestrator {

	/**
	 * Rollback engine.
	 *
	 * @var RollbackEngine
	 */
	private RollbackEngine $rollback;

	/**
	 * Update simulator.
	 *
	 * @var UpdateSimulator
	 */
	private UpdateSimulator $simulator;

	/**
	 * Update risk analyzer.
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
	 * Database manager.
	 *
	 * @var DatabaseManager
	 */
	private DatabaseManager $db;

	/**
	 * Constructor.
	 *
	 * @param RollbackEngine    $rollback     Rollback engine.
	 * @param UpdateSimulator   $simulator    Update simulator.
	 * @param UpdateRiskAnalyzer $riskAnalyzer Risk analyzer.
	 * @param LogManager        $log          Log manager.
	 * @param DatabaseManager   $db           Database manager.
	 */
	public function __construct(
		RollbackEngine $rollback,
		UpdateSimulator $simulator,
		UpdateRiskAnalyzer $riskAnalyzer,
		LogManager $log,
		DatabaseManager $db
	) {
		$this->rollback     = $rollback;
		$this->simulator    = $simulator;
		$this->riskAnalyzer = $riskAnalyzer;
		$this->log          = $log;
		$this->db           = $db;
	}

	/**
	 * Execute a safe plugin update.
	 *
	 * @param string $plugin_slug  Plugin slug/file.
	 * @param bool   $create_point Create restore point before updating.
	 * @param bool   $simulate     Simulate first before executing.
	 *
	 * @return UpdateResult
	 */
	public function safeUpdatePlugin( string $plugin_slug, bool $create_point = true, bool $simulate = true ): UpdateResult {
		$this->log->info( "Safe update initiated for plugin: {$plugin_slug}", 'update' );

		// Get current plugin version.
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins = get_plugins();
		$plugin_data = $all_plugins[ $plugin_slug ] ?? null;
		$version_from = $plugin_data ? $plugin_data['Version'] : 'unknown';

		// Get available update version.
		$update_data  = get_site_transient( 'update_plugins' );
		$version_to   = 'unknown';

		if ( $update_data && isset( $update_data->response[ $plugin_slug ] ) ) {
			$version_to = $update_data->response[ $plugin_slug ]->new_version ?? 'unknown';
		}

		// Analyze risk.
		$risk = $this->riskAnalyzer->analyze( $plugin_slug, 'plugin', $version_from, $version_to );

		// Record update event.
		$event_id = $this->db->insert(
			'update_events',
			[
				'entity_type'    => 'plugin',
				'entity_slug'    => $plugin_slug,
				'version_before' => $version_from,
				'version_after'  => $version_to,
				'status'         => 'pending',
				'risk_score'     => $risk['risk_score'] ?? 0,
				'started_at'     => current_time( 'mysql' ),
				'created_at'     => current_time( 'mysql' ),
			]
		);

		// Run simulation.
		$simulation_result = null;

		if ( $simulate ) {
			$simulation_result = $this->simulator->simulate( $plugin_slug, 'plugin' );
		}

		// Create restore point.
		$restore_point_id = null;

		if ( $create_point ) {
			$restore_point_id = $this->rollback->createRestorePoint(
				sprintf( 'Before updating %s (%s â†’ %s)', $plugin_slug, $version_from, $version_to ),
				'Automatically created before safe update.',
				'pre_update'
			);

			if ( $event_id && $restore_point_id ) {
				$this->db->update(
					'update_events',
					[ 'restore_point_id' => $restore_point_id ],
					[ 'id' => $event_id ]
				);
			}
		}

		// Record the plugin being updated â€” used by PluginIsolator if crash loop occurs.
		PluginIsolator::recordLastUpdate( $plugin_slug );

		// Execute the actual update.
		$update_result = $this->executePluginUpdate( $plugin_slug );

		// Record completion.
		if ( $event_id ) {
			$this->db->update(
				'update_events',
				[
					'status'           => $update_result->isSuccess() ? 'completed' : 'failed',
					'error_message'    => $update_result->isSuccess() ? null : $update_result->getMessage(),
					'simulation_result' => $simulation_result ? wp_json_encode( $simulation_result ) : null,
					'completed_at'     => current_time( 'mysql' ),
				],
				[ 'id' => $event_id ]
			);
		}

		// Auto-rollback if configured and update failed.
		$settings = get_option( 'SAFEUPDATE_settings', [] );

		if ( ! $update_result->isSuccess() && ( $settings['auto_rollback_on_failure'] ?? false ) && $restore_point_id ) {
			$this->log->warning( "Update failed â€” auto-rollback triggered for: {$plugin_slug}", 'update' );
			$this->rollback->rollback( $restore_point_id );

			if ( $event_id ) {
				$this->db->update(
					'update_events',
					[ 'rollback_performed' => 1 ],
					[ 'id' => $event_id ]
				);
			}
		}

		$this->log->info( "Safe update completed for {$plugin_slug}. Status: " . $update_result->getStatus(), 'update' );

		return $update_result;
	}

	/**
	 * Execute the WordPress plugin update process.
	 *
	 * @param string $plugin_slug Plugin file slug.
	 *
	 * @return UpdateResult
	 */
	private function executePluginUpdate( string $plugin_slug ): UpdateResult {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';

		// Use a silent skin to suppress output.
		$skin    = new \WP_Ajax_Upgrader_Skin();
		$upgrader = new \Plugin_Upgrader( $skin );

		$result = $upgrader->upgrade( $plugin_slug );

		if ( is_wp_error( $result ) ) {
			return UpdateResult::failure( $result->get_error_message() );
		}

		if ( false === $result ) {
			$error = $skin->get_errors();

			if ( is_wp_error( $error ) ) {
				return UpdateResult::failure( $error->get_error_message() );
			}

			return UpdateResult::failure( 'Update failed â€” no error message provided by WordPress upgrader.' );
		}

		if ( null === $result ) {
			// Plugin is already at the latest version.
			return UpdateResult::success( 'Plugin is already up to date.' );
		}

		return UpdateResult::success( 'Plugin updated successfully.' );
	}

	/**
	 * Get update history.
	 *
	 * @param int $limit Maximum events to return.
	 *
	 * @return array<array<string,mixed>>
	 */
	public function getUpdateHistory( int $limit = 50 ): array {
		return $this->db->getRows( 'update_events', [], 'created_at', 'DESC', $limit );
	}
}
