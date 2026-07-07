<?php
/**
 * Dashboard Endpoint â€” summary data for the main dashboard.
 *
 * @package SafeUpdateAI\API\Endpoints
 */

declare(strict_types=1);

namespace SafeUpdateAI\API\Endpoints;

use SafeUpdateAI\Conflicts\ConflictScanner;
use SafeUpdateAI\Database\DatabaseManager;
use SafeUpdateAI\Health\SiteHealthAnalyzer;
use SafeUpdateAI\Rollback\RollbackEngine;
use SafeUpdateAI\Updates\UpdateRiskAnalyzer;
use WP_REST_Request;
use WP_REST_Response;

/**
 * GET /wp-json/safeupdate/v1/dashboard
 */
class DashboardEndpoint extends AbstractEndpoint {

	/**
	 * Register routes.
	 *
	 * @param string $namespace REST namespace.
	 *
	 * @return void
	 */
	public function register( string $namespace ): void {
		register_rest_route(
			$namespace,
			'/dashboard',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handleGet' ],
				'permission_callback' => [ $this, 'requireViewPermission' ],
			]
		);
	}

	/**
	 * Handle GET /dashboard.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleGet( WP_REST_Request $request ): WP_REST_Response {
		global $wp_version;

		/** @var UpdateRiskAnalyzer $risk_analyzer */
		$risk_analyzer = $this->container->make( UpdateRiskAnalyzer::class );

		/** @var ConflictScanner $conflict_scanner */
		$conflict_scanner = $this->container->make( ConflictScanner::class );

		/** @var SiteHealthAnalyzer $health_analyzer */
		$health_analyzer = $this->container->make( SiteHealthAnalyzer::class );

		/** @var RollbackEngine $rollback */
		$rollback = $this->container->make( RollbackEngine::class );

		/** @var DatabaseManager $db */
		$db = $this->container->make( DatabaseManager::class );

		// Pending updates count.
		$pending_updates = $risk_analyzer->analyzeAllPendingUpdates();

		// Recent conflicts.
		$conflicts        = $conflict_scanner->getSavedConflicts( true, 10 );
		$conflict_count   = count( $conflicts );
		$critical_count   = count(
			array_filter( $conflicts, fn( $c ) => ( $c['severity'] ?? '' ) === 'critical' )
		);

		// Health scores.
		$health = $health_analyzer->getLatestScores();

		// Restore points.
		$restore_count = $db->count( 'restore_points', [ 'status' => 'active' ] );

		// Recent update events.
		$recent_updates = $db->getRows( 'update_events', [], 'created_at', 'DESC', 5 );

		// AI status.
		$settings = get_option( 'SAFEUPDATE_settings', [] );

		$data = [
			'site_info'          => [
				'wp_version'  => $wp_version,
				'php_version' => PHP_VERSION,
				'site_url'    => get_site_url(),
				'is_multisite' => is_multisite(),
			],
			'update_summary'     => [
				'pending_count'  => count( $pending_updates ),
				'critical_count' => count( array_filter( $pending_updates, fn( $u ) => ( $u['risk_level'] ?? '' ) === 'critical' ) ),
				'high_risk_count' => count( array_filter( $pending_updates, fn( $u ) => in_array( $u['risk_level'] ?? '', [ 'critical', 'high' ], true ) ) ),
				'pending_updates' => array_slice( $pending_updates, 0, 5 ),
			],
			'conflict_summary'   => [
				'total_count'    => $conflict_count,
				'critical_count' => $critical_count,
				'recent'         => array_slice( $conflicts, 0, 3 ),
			],
			'health_scores'      => $health,
			'restore_points'     => [
				'count'          => $restore_count,
				'recent'         => $rollback->getRestorePoints( 3 ),
			],
			'recent_updates'     => $recent_updates,
			'ai_status'          => [
				'enabled'    => ! empty( $settings['ai_enabled'] ),
				'provider'   => $settings['ai_provider'] ?? '',
				'configured' => ! empty( $settings['ai_provider'] ),
			],
		];

		return $this->success( $data );
	}
}
