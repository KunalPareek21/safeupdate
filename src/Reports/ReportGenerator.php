<?php
/**
 * Report Generator â€” produces structured site reports and data exports.
 *
 * Provides four report types:
 * - Summary:        Current site state (health, conflicts, activity overview)
 * - Update History: Detailed update log with risk scores and outcomes
 * - Conflict:       All conflicts grouped by severity
 * - Activity Export: CSV or JSON export of structured log entries
 *
 * @package SafeUpdateAI\Reports
 */

declare(strict_types=1);

namespace SafeUpdateAI\Reports;

use SafeUpdateAI\Conflicts\ConflictScanner;
use SafeUpdateAI\Database\DatabaseManager;
use SafeUpdateAI\Health\SiteHealthAnalyzer;
use SafeUpdateAI\Logs\LogManager;

/**
 * Generates structured site health and update reports.
 */
class ReportGenerator {

	/**
	 * Database manager.
	 *
	 * @var DatabaseManager
	 */
	private DatabaseManager $db;

	/**
	 * Site health analyzer.
	 *
	 * @var SiteHealthAnalyzer
	 */
	private SiteHealthAnalyzer $health;

	/**
	 * Conflict scanner.
	 *
	 * @var ConflictScanner
	 */
	private ConflictScanner $conflicts;

	/**
	 * Log manager.
	 *
	 * @var LogManager
	 */
	private LogManager $log;

	/**
	 * Constructor.
	 *
	 * @param DatabaseManager    $db        Database manager.
	 * @param SiteHealthAnalyzer $health    Health analyzer.
	 * @param ConflictScanner    $conflicts Conflict scanner.
	 * @param LogManager         $log       Log manager.
	 */
	public function __construct(
		DatabaseManager $db,
		SiteHealthAnalyzer $health,
		ConflictScanner $conflicts,
		LogManager $log
	) {
		$this->db        = $db;
		$this->health    = $health;
		$this->conflicts = $conflicts;
		$this->log       = $log;
	}

	/**
	 * Generate the legacy full-site report (kept for backwards compatibility).
	 *
	 * @return array<string,mixed>
	 */
	public function generate(): array {
		return $this->generateSummaryReport();
	}

	/**
	 * Generate a summary report of current site state.
	 *
	 * Returns the most-relevant cross-section of data:
	 * current health scores, conflict totals, last 30 days of update
	 * activity, recovery events, and AI usage.
	 *
	 * @return array<string,mixed>
	 */
	public function generateSummaryReport(): array {
		$health_data = $this->health->analyze();
		$conflicts   = $this->conflicts->getSavedConflicts( false, 1000 );

		// Conflict breakdown by severity.
		$conflict_totals = [
			'total'    => count( $conflicts ),
			'critical' => 0,
			'high'     => 0,
			'medium'   => 0,
			'low'      => 0,
		];
		foreach ( $conflicts as $c ) {
			$sev = $c['severity'] ?? 'medium';
			if ( isset( $conflict_totals[ $sev ] ) ) {
				++$conflict_totals[ $sev ];
			}
		}

		// Update activity â€” last 30 days.
		$cutoff       = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
		$update_rows  = $this->db->query(
			"SELECT status, COUNT(*) as count FROM {$this->db->table('update_events')} WHERE created_at >= %s GROUP BY status",
			[ $cutoff ]
		);

		$update_summary = [ 'total' => 0, 'success' => 0, 'failed' => 0, 'rolled_back' => 0 ];
		foreach ( $update_rows as $row ) {
			$update_summary['total'] += (int) $row['count'];
			$status = $row['status'] ?? '';
			if ( isset( $update_summary[ $status ] ) ) {
				$update_summary[ $status ] = (int) $row['count'];
			}
		}

		// Restore points count.
		$restore_count = $this->db->count( 'restore_points', [ 'status' => 'active' ] );

		// AI usage â€” last 30 days.
		$ai_rows = $this->db->query(
			"SELECT SUM(tokens_input) as input, SUM(tokens_output) as output, COUNT(*) as requests
			 FROM {$this->db->table('ai_usage')} WHERE created_at >= %s",
			[ $cutoff ]
		);
		$ai_usage = [
			'requests'      => (int) ( $ai_rows[0]['requests'] ?? 0 ),
			'tokens_input'  => (int) ( $ai_rows[0]['input']    ?? 0 ),
			'tokens_output' => (int) ( $ai_rows[0]['output']   ?? 0 ),
		];

		// Recovery events in logs.
		$recovery_count = $this->db->count( 'logs', [ 'context' => 'recovery' ] );

		return [
			'generated_at'    => current_time( 'mysql' ),
			'site_url'        => get_site_url(),
			'site_name'       => get_bloginfo( 'name' ),
			'plugin_version'  => defined( 'SAFEUPDATE_VERSION' ) ? SAFEUPDATE_VERSION : 'unknown',
			'health'          => [
				'stability_score'    => $health_data['stability_score']    ?? 0,
				'update_risk_score'  => $health_data['update_risk_score']  ?? 0,
				'plugin_trust_score' => $health_data['plugin_trust_score'] ?? 0,
				'issues_count'       => count( $health_data['issues'] ?? [] ),
			],
			'conflicts'       => $conflict_totals,
			'updates_30d'     => $update_summary,
			'restore_points'  => $restore_count,
			'recovery_events' => $recovery_count,
			'ai_usage_30d'    => $ai_usage,
		];
	}

	/**
	 * Generate a detailed update history report.
	 *
	 * @param int $days Number of days to look back (default: 30, max: 365).
	 * @return array<string,mixed>
	 */
	public function generateUpdateHistoryReport( int $days = 30 ): array {
		$days   = max( 1, min( 365, $days ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		$rows = $this->db->query(
			"SELECT * FROM {$this->db->table('update_events')}
			 WHERE created_at >= %s
			 ORDER BY created_at DESC
			 LIMIT 500",
			[ $cutoff ]
		);

		// Aggregate stats.
		$stats = [
			'total'           => count( $rows ),
			'success'         => 0,
			'failed'          => 0,
			'rolled_back'     => 0,
			'avg_risk_score'  => 0,
		];

		$risk_total = 0;
		foreach ( $rows as &$row ) {
			$status = $row['status'] ?? '';
			if ( isset( $stats[ $status ] ) ) {
				++$stats[ $status ];
			}
			$risk_total += (int) ( $row['risk_score'] ?? 0 );

			// Decode JSON simulation result for readability.
			if ( ! empty( $row['simulation_result'] ) ) {
				$decoded = json_decode( $row['simulation_result'], true );
				if ( is_array( $decoded ) ) {
					$row['simulation_result'] = $decoded;
				}
			}
		}
		unset( $row );

		if ( $stats['total'] > 0 ) {
			$stats['avg_risk_score'] = (int) round( $risk_total / $stats['total'] );
		}

		return [
			'generated_at' => current_time( 'mysql' ),
			'period_days'  => $days,
			'stats'        => $stats,
			'events'       => $rows,
		];
	}

	/**
	 * Generate a conflict report grouped by severity.
	 *
	 * @return array<string,mixed>
	 */
	public function generateConflictReport(): array {
		$all = $this->conflicts->getSavedConflicts( false, 1000 );

		$grouped = [
			'critical' => [],
			'high'     => [],
			'medium'   => [],
			'low'      => [],
		];

		foreach ( $all as $conflict ) {
			$sev = $conflict['severity'] ?? 'medium';
			if ( ! isset( $grouped[ $sev ] ) ) {
				$sev = 'medium';
			}
			$grouped[ $sev ][] = $conflict;
		}

		$totals = [];
		foreach ( $grouped as $sev => $items ) {
			$totals[ $sev ] = count( $items );
		}

		return [
			'generated_at'   => current_time( 'mysql' ),
			'total_conflicts' => count( $all ),
			'totals_by_severity' => $totals,
			'conflicts'      => $grouped,
		];
	}

	/**
	 * Generate an activity log export.
	 *
	 * Supports two formats: 'json' (default) and 'csv'.
	 * Returns a string ready to be sent as a file download.
	 *
	 * @param string $format 'json' or 'csv'.
	 * @param int    $limit  Max rows to export (default: 1000, max: 5000).
	 * @return string Formatted export content.
	 */
	public function generateActivityExport( string $format = 'json', int $limit = 1000 ): string {
		$limit = max( 1, min( 5000, $limit ) );
		$rows  = $this->db->getRows( 'logs', [], 'created_at', 'DESC', $limit );

		if ( 'csv' === $format ) {
			return $this->buildCsvExport( $rows );
		}

		return (string) wp_json_encode(
			[
				'generated_at' => current_time( 'mysql' ),
				'site_url'     => get_site_url(),
				'total'        => count( $rows ),
				'logs'         => $rows,
			],
			JSON_PRETTY_PRINT
		);
	}

	/**
	 * Build a CSV string from log rows.
	 *
	 * @param array<array<string,mixed>> $rows Log rows.
	 * @return string CSV content.
	 */
	private function buildCsvExport( array $rows ): string {
		if ( empty( $rows ) ) {
			return "id,level,context,message,created_at\n";
		}

		$output = fopen( 'php://temp', 'r+' );
		if ( false === $output ) {
			return '';
		}

		// Header row.
		fputcsv( $output, [ 'id', 'level', 'context', 'message', 'data', 'created_at' ] );

		foreach ( $rows as $row ) {
			fputcsv( $output, [
				$row['id']         ?? '',
				$row['level']      ?? '',
				$row['context']    ?? '',
				$row['message']    ?? '',
				$row['data']       ?? '',
				$row['created_at'] ?? '',
			] );
		}

		rewind( $output );
		$csv = stream_get_contents( $output );
		fclose( $output );

		return $csv ?: '';
	}
}
