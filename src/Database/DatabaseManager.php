<?php
/**
 * Database Manager â€” manages all plugin database tables and queries.
 *
 * @package SafeUpdateAI\Database
 */

declare(strict_types=1);

namespace SafeUpdateAI\Database;

/**
 * Manages custom database tables for SafeUpdate AI.
 *
 * Tables:
 * - SAFEUPDATE_restore_points   â€” rollback checkpoints
 * - SAFEUPDATE_update_events    â€” update history and results
 * - SAFEUPDATE_conflicts        â€” detected conflict records
 * - SAFEUPDATE_health_snapshots â€” site health snapshots over time
 * - SAFEUPDATE_logs             â€” structured event log
 * - SAFEUPDATE_usage         â€” AI token usage tracking
 */
class DatabaseManager {

	/**
	 * WordPress database object.
	 *
	 * @var \wpdb
	 */
	private \wpdb $db;

	/**
	 * Current database schema version.
	 *
	 * @var int
	 */
	private const SCHEMA_VERSION = 1;

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->db = $wpdb;
	}

	/**
	 * Get prefixed table name.
	 *
	 * @param string $table Unprefixed table name.
	 *
	 * @return string Full prefixed table name.
	 */
	public function table( string $table ): string {
		return $this->db->prefix . 'SAFEUPDATE_' . $table;
	}

	/**
	 * Create all required database tables.
	 *
	 * Uses dbDelta() for safe schema upgrades.
	 *
	 * @return void
	 */
	public function createTables(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $this->db->get_charset_collate();

		// Restore points table.
		$sql[] = "CREATE TABLE {$this->table('restore_points')} (
			id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			name        VARCHAR(255) NOT NULL,
			description TEXT,
			type        VARCHAR(50) NOT NULL DEFAULT 'manual',
			status      VARCHAR(50) NOT NULL DEFAULT 'active',
			snapshot    LONGTEXT NOT NULL,
			created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			expires_at  DATETIME,
			PRIMARY KEY  (id),
			KEY type (type),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset_collate};";

		// Update events table.
		$sql[] = "CREATE TABLE {$this->table('update_events')} (
			id                   BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			restore_point_id     BIGINT(20) UNSIGNED,
			entity_type          VARCHAR(50) NOT NULL,
			entity_slug          VARCHAR(255) NOT NULL,
			version_before       VARCHAR(100),
			version_after        VARCHAR(100),
			status               VARCHAR(50) NOT NULL DEFAULT 'pending',
			risk_score           TINYINT(3) UNSIGNED DEFAULT 0,
			simulation_result    LONGTEXT,
			rollback_performed   TINYINT(1) NOT NULL DEFAULT 0,
			error_message        TEXT,
			started_at           DATETIME,
			completed_at         DATETIME,
			created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY entity_type (entity_type),
			KEY entity_slug (entity_slug),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset_collate};";

		// Conflicts table.
		$sql[] = "CREATE TABLE {$this->table('conflicts')} (
			id              BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			conflict_type   VARCHAR(100) NOT NULL,
			severity        VARCHAR(20) NOT NULL DEFAULT 'medium',
			severity_score  TINYINT(3) UNSIGNED DEFAULT 0,
			plugin_a        VARCHAR(255),
			plugin_b        VARCHAR(255),
			description     TEXT NOT NULL,
			raw_data        LONGTEXT,
			resolved        TINYINT(1) NOT NULL DEFAULT 0,
			resolved_at     DATETIME,
			detected_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY conflict_type (conflict_type),
			KEY severity (severity),
			KEY resolved (resolved),
			KEY detected_at (detected_at)
		) {$charset_collate};";

		// Health snapshots table.
		$sql[] = "CREATE TABLE {$this->table('health_snapshots')} (
			id                 BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			stability_score    TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
			update_risk_score  TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
			plugin_trust_score TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
			snapshot_data      LONGTEXT NOT NULL,
			created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY stability_score (stability_score),
			KEY created_at (created_at)
		) {$charset_collate};";

		// Structured log table.
		$sql[] = "CREATE TABLE {$this->table('logs')} (
			id         BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			level      VARCHAR(20) NOT NULL DEFAULT 'info',
			context    VARCHAR(100) NOT NULL DEFAULT 'general',
			message    TEXT NOT NULL,
			data       LONGTEXT,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY level (level),
			KEY context (context),
			KEY created_at (created_at)
		) {$charset_collate};";

		// AI usage tracking table.
		$sql[] = "CREATE TABLE {$this->table('ai_usage')} (
			id             BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			provider       VARCHAR(50) NOT NULL,
			model          VARCHAR(100) NOT NULL,
			tokens_input   INT(10) UNSIGNED NOT NULL DEFAULT 0,
			tokens_output  INT(10) UNSIGNED NOT NULL DEFAULT 0,
			request_type   VARCHAR(100),
			status         VARCHAR(20) NOT NULL DEFAULT 'success',
			latency_ms     INT(10) UNSIGNED,
			created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY provider (provider),
			KEY created_at (created_at)
		) {$charset_collate};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		update_option( 'SAFEUPDATE_db_version', self::SCHEMA_VERSION );
	}

	/**
	 * Insert a record and return the inserted ID.
	 *
	 * @param string               $table  Unprefixed table name.
	 * @param array<string, mixed> $data   Column => value pairs.
	 * @param array<string>        $format Optional format array.
	 *
	 * @return int|false Inserted ID or false on failure.
	 */
	public function insert( string $table, array $data, array $format = [] ): int|false {
		$result = $this->db->insert( $this->table( $table ), $data, $format ?: null );

		if ( false === $result ) {
			return false;
		}

		return (int) $this->db->insert_id;
	}

	/**
	 * Update records.
	 *
	 * @param string               $table        Unprefixed table name.
	 * @param array<string, mixed> $data         New values.
	 * @param array<string, mixed> $where        WHERE clause.
	 * @param array<string>        $format       Format for $data.
	 * @param array<string>        $where_format Format for $where.
	 *
	 * @return int|false Rows affected or false on failure.
	 */
	public function update( string $table, array $data, array $where, array $format = [], array $where_format = [] ): int|false {
		return $this->db->update(
			$this->table( $table ),
			$data,
			$where,
			$format ?: null,
			$where_format ?: null
		);
	}

	/**
	 * Delete records.
	 *
	 * @param string               $table        Unprefixed table name.
	 * @param array<string, mixed> $where        WHERE clause.
	 * @param array<string>        $where_format Format for $where.
	 *
	 * @return int|false Rows affected or false on failure.
	 */
	public function delete( string $table, array $where, array $where_format = [] ): int|false {
		return $this->db->delete(
			$this->table( $table ),
			$where,
			$where_format ?: null
		);
	}

	/**
	 * Get a single row.
	 *
	 * @param string               $table  Unprefixed table name.
	 * @param array<string, mixed> $where  WHERE clause.
	 * @param string               $output Output type (ARRAY_A, OBJECT, etc.).
	 *
	 * @return array<string,mixed>|object|null
	 */
	public function getRow( string $table, array $where, string $output = ARRAY_A ): array|object|null {
		$conditions = [];
		$values     = [];

		foreach ( $where as $column => $value ) {
			$conditions[] = "`{$column}` = %s";
			$values[]     = $value;
		}

		$where_clause = implode( ' AND ', $conditions );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$query = $this->db->prepare( "SELECT * FROM {$this->table( $table )} WHERE {$where_clause} LIMIT 1", ...$values );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $this->db->get_row( $query, $output );
	}

	/**
	 * Get multiple rows with pagination.
	 *
	 * @param string               $table   Unprefixed table name.
	 * @param array<string, mixed> $where   WHERE clause (empty = all rows).
	 * @param string               $orderby Column to order by.
	 * @param string               $order   ASC or DESC.
	 * @param int                  $limit   Max rows to return.
	 * @param int                  $offset  Offset for pagination.
	 *
	 * @return array<array<string,mixed>>
	 */
	public function getRows(
		string $table,
		array $where = [],
		string $orderby = 'id',
		string $order = 'DESC',
		int $limit = 50,
		int $offset = 0
	): array {
		$order    = strtoupper( $order ) === 'ASC' ? 'ASC' : 'DESC';
		$orderby  = preg_replace( '/[^a-zA-Z0-9_]/', '', $orderby );
		$limit    = max( 1, min( 500, $limit ) );
		$offset   = max( 0, $offset );

		$conditions = [];
		$values     = [];

		foreach ( $where as $column => $value ) {
			$conditions[] = "`{$column}` = %s";
			$values[]     = $value;
		}

		$where_clause  = $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '';
		$values[]      = $limit;
		$values[]      = $offset;

		$query = $this->db->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM {$this->table( $table )} {$where_clause} ORDER BY `{$orderby}` {$order} LIMIT %d OFFSET %d",
			...$values
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$results = $this->db->get_results( $query, ARRAY_A );

		return $results ?? [];
	}

	/**
	 * Count rows matching WHERE clause.
	 *
	 * @param string               $table Unprefixed table name.
	 * @param array<string, mixed> $where WHERE clause.
	 *
	 * @return int
	 */
	public function count( string $table, array $where = [] ): int {
		$conditions = [];
		$values     = [];

		foreach ( $where as $column => $value ) {
			$conditions[] = "`{$column}` = %s";
			$values[]     = $value;
		}

		$where_clause = $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '';

		$query = empty( $values )
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			? "SELECT COUNT(*) FROM {$this->table( $table )} {$where_clause}"
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: $this->db->prepare( "SELECT COUNT(*) FROM {$this->table( $table )} {$where_clause}", ...$values );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $this->db->get_var( $query );
	}

	/**
	 * Run custom prepared query and return results.
	 *
	 * @param string            $query  Prepared SQL query.
	 * @param array<int, mixed> $values Query values.
	 *
	 * @return array<array<string,mixed>>
	 */
	public function query( string $query, array $values = [] ): array {
		if ( ! empty( $values ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$query = $this->db->prepare( $query, ...$values );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$results = $this->db->get_results( $query, ARRAY_A );

		return $results ?? [];
	}

	/**
	 * Get the last database error.
	 *
	 * @return string
	 */
	public function getLastError(): string {
		return $this->db->last_error;
	}
}
