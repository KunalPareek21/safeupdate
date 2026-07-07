<?php
/**
 * Site Health Analyzer — tracks stability, plugin trust, and update risk scores.
 *
 * @package SafeUpdateAI\Health
 */

declare(strict_types=1);

namespace SafeUpdateAI\Health;

use SafeUpdateAI\Database\DatabaseManager;
use SafeUpdateAI\Logs\LogManager;

/**
 * Analyzes site health and produces stability/risk scores.
 *
 * Scores:
 * - stability_score    (0-100) — overall site stability.
 * - update_risk_score  (0-100) — risk level of pending updates.
 * - plugin_trust_score (0-100) — trustworthiness of installed plugins.
 */
class SiteHealthAnalyzer {

	/** @var DatabaseManager */
	private DatabaseManager $db;

	/** @var LogManager */
	private LogManager $log;

	/**
	 * Constructor.
	 *
	 * @param DatabaseManager $db  Database manager.
	 * @param LogManager      $log Log manager.
	 */
	public function __construct( DatabaseManager $db, LogManager $log ) {
		$this->db  = $db;
		$this->log = $log;
	}

	/**
	 * Run a full site health analysis.
	 *
	 * @return array<string,mixed>
	 */
	public function analyze(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		global $wp_version;

		$all_plugins    = get_plugins();
		$active_plugins = (array) get_option( 'active_plugins', [] );
		$update_data    = get_site_transient( 'update_plugins' );
		$pending_updates = $update_data ? array_keys( $update_data->response ?? [] ) : [];

		// --- Stability Score ---
		$stability       = 100;
		$stability_notes = [];

		// Deduct for recent failed updates.
		$failed_updates = $this->db->count( 'update_events', [ 'status' => 'failed' ] );
		if ( $failed_updates > 0 ) {
			$deduct        = min( 30, $failed_updates * 10 );
			$stability    -= $deduct;
			$stability_notes[] = "Recent failed updates: -{$deduct} points.";
		}

		// Deduct for unresolved critical conflicts.
		$critical_conflicts = $this->db->count( 'conflicts', [ 'resolved' => 0, 'severity' => 'critical' ] );
		if ( $critical_conflicts > 0 ) {
			$deduct        = min( 25, $critical_conflicts * 12 );
			$stability    -= $deduct;
			$stability_notes[] = "Critical unresolved conflicts: -{$deduct} points.";
		}

		// Deduct for no restore points.
		$restore_count = $this->db->count( 'restore_points', [ 'status' => 'active' ] );
		if ( $restore_count === 0 ) {
			$stability    -= 10;
			$stability_notes[] = 'No restore points created: -10 points.';
		}

		// Deduct for too many pending updates (security risk).
		$pending_count = count( $pending_updates );
		if ( $pending_count > 5 ) {
			$deduct        = min( 15, ( $pending_count - 5 ) * 2 );
			$stability    -= $deduct;
			$stability_notes[] = "Many pending updates ({$pending_count}): -{$deduct} points.";
		}

		// --- Update Risk Score ---
		$update_risk = 0;

		if ( $pending_count > 0 ) {
			$update_risk += min( 40, $pending_count * 8 );
		}

		// Major WordPress core update pending.
		$core_updates = get_site_transient( 'update_core' );
		if ( $core_updates && ! empty( $core_updates->updates ) ) {
			foreach ( $core_updates->updates as $update ) {
				if ( 'upgrade' === $update->response ) {
					$update_risk += 20;
					break;
				}
			}
		}

		// --- Plugin Trust Score ---
		$trust       = 100;
		$trust_notes = [];

		$inactive_count = count( $all_plugins ) - count( $active_plugins );
		if ( $inactive_count > 5 ) {
			$deduct       = min( 15, $inactive_count * 2 );
			$trust       -= $deduct;
			$trust_notes[] = "Many inactive plugins ({$inactive_count}): -{$deduct} points.";
		}

		// Check for abandoned plugins.
		$abandoned_count = 0;
		if ( $update_data && isset( $update_data->no_update ) ) {
			foreach ( $update_data->no_update as $plugin_data ) {
				if ( isset( $plugin_data->last_updated ) ) {
					$days = ( time() - strtotime( $plugin_data->last_updated ) ) / DAY_IN_SECONDS;
					if ( $days > 730 ) {
						$abandoned_count++;
					}
				}
			}
		}

		if ( $abandoned_count > 0 ) {
			$deduct       = min( 20, $abandoned_count * 5 );
			$trust       -= $deduct;
			$trust_notes[] = "Potentially abandoned plugins ({$abandoned_count}): -{$deduct} points.";
		}

		// Clamp scores.
		$stability_score    = max( 0, min( 100, (int) $stability ) );
		$update_risk_score  = max( 0, min( 100, (int) $update_risk ) );
		$plugin_trust_score = max( 0, min( 100, (int) $trust ) );

		$snapshot_data = compact(
			'stability_score',
			'update_risk_score',
			'plugin_trust_score',
			'stability_notes',
			'trust_notes',
			'pending_count',
			'active_plugins',
			'failed_updates',
			'restore_count',
			'abandoned_count'
		);

		// Save health snapshot.
		$this->db->insert(
			'health_snapshots',
			[
				'stability_score'    => $stability_score,
				'update_risk_score'  => $update_risk_score,
				'plugin_trust_score' => $plugin_trust_score,
				'snapshot_data'      => wp_json_encode( $snapshot_data ),
				'created_at'         => current_time( 'mysql' ),
			]
		);

		// Gather additional server info.
		$memory_limit       = ini_get( 'memory_limit' );
		$max_execution_time = (int) ini_get( 'max_execution_time' );

		global $wpdb;
		$mysql_version = $wpdb->get_var( 'SELECT VERSION()' );
		$active_theme  = wp_get_theme()->get( 'Name' );

		return [
			// Flat score fields (primary API shape).
			'stability_score'    => $stability_score,
			'update_risk_score'  => $update_risk_score,
			'plugin_trust_score' => $plugin_trust_score,
			// Environment.
			'wp_version'         => $wp_version,
			'php_version'        => PHP_VERSION,
			'mysql_version'      => is_string( $mysql_version ) ? $mysql_version : '',
			'memory_limit'       => is_string( $memory_limit ) ? $memory_limit : '',
			'max_execution_time' => $max_execution_time,
			'active_theme'       => is_string( $active_theme ) ? $active_theme : '',
			'total_plugins'      => count( $all_plugins ),
			'pending_updates'    => $pending_count,
			// Diagnostics.
			'issues'             => array_merge( $stability_notes, $trust_notes ),
			'recommendations'    => $this->buildRecommendations(
				$stability_score,
				$update_risk_score,
				$plugin_trust_score,
				$pending_count,
				$restore_count,
				$abandoned_count
			),
			// Legacy nested shape (used by dashboard endpoint).
			'scores' => [
				'stability'    => $stability_score,
				'update_risk'  => $update_risk_score,
				'plugin_trust' => $plugin_trust_score,
			],
		];
	}

	/**
	 * Build human-readable recommendations based on current scores.
	 *
	 * @param int $stability    Stability score.
	 * @param int $update_risk  Update risk score.
	 * @param int $plugin_trust Plugin trust score.
	 * @param int $pending      Pending update count.
	 * @param int $restore      Restore point count.
	 * @param int $abandoned    Abandoned plugin count.
	 *
	 * @return string[]
	 */
	private function buildRecommendations(
		int $stability,
		int $update_risk,
		int $plugin_trust,
		int $pending,
		int $restore,
		int $abandoned
	): array {
		$recs = [];

		if ( $restore === 0 ) {
			$recs[] = 'Create a restore point before applying any updates.';
		}

		if ( $pending > 0 ) {
			$recs[] = "Apply the {$pending} pending update(s) to improve security and stability.";
		}

		if ( $abandoned > 0 ) {
			$recs[] = "Review the {$abandoned} potentially abandoned plugin(s) and consider replacements.";
		}

		if ( $stability < 60 ) {
			$recs[] = 'Investigate and resolve recent update failures to improve stability.';
		}

		if ( $plugin_trust < 60 ) {
			$recs[] = 'Deactivate and remove unused plugins to improve your plugin trust score.';
		}

		return $recs;
	}

	/**
	 * Get the latest stored health scores.
	 *
	 * @return array<string,int>
	 */
	public function getLatestScores(): array {
		$rows = $this->db->getRows( 'health_snapshots', [], 'created_at', 'DESC', 1 );

		if ( empty( $rows ) ) {
			return [
				'stability'    => 0,
				'update_risk'  => 0,
				'plugin_trust' => 0,
			];
		}

		$row = $rows[0];

		return [
			'stability'    => (int) ( $row['stability_score']    ?? 0 ),
			'update_risk'  => (int) ( $row['update_risk_score']  ?? 0 ),
			'plugin_trust' => (int) ( $row['plugin_trust_score'] ?? 0 ),
		];
	}

	/**
	 * Get health score history.
	 *
	 * @param int $limit Number of snapshots.
	 *
	 * @return array<array<string,mixed>>
	 */
	public function getHistory( int $limit = 30 ): array {
		$rows = $this->db->getRows( 'health_snapshots', [], 'created_at', 'DESC', $limit );

		return array_map( function ( array $row ): array {
			return [
				'date'               => substr( (string) $row['created_at'], 0, 10 ),
				'stability_score'    => (int) $row['stability_score'],
				'update_risk_score'  => (int) $row['update_risk_score'],
				'plugin_trust_score' => (int) $row['plugin_trust_score'],
			];
		}, $rows );
	}
}
