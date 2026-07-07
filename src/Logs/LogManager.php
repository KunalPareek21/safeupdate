<?php
/**
 * Log Manager — structured event logging.
 *
 * @package SafeUpdateAI\Logs
 */

declare(strict_types=1);

namespace SafeUpdateAI\Logs;

use SafeUpdateAI\Database\DatabaseManager;

/**
 * Provides structured logging for all SafeUpdate AI events.
 *
 * Log levels follow PSR-3 conventions: emergency, alert, critical,
 * error, warning, notice, info, debug.
 */
class LogManager {

	/**
	 * Database manager.
	 *
	 * @var DatabaseManager
	 */
	private DatabaseManager $db;

	/**
	 * In-memory buffer for high-frequency events.
	 *
	 * @var array<array<string,mixed>>
	 */
	private array $buffer = [];

	/**
	 * Buffer size before auto-flush.
	 *
	 * @var int
	 */
	private const BUFFER_SIZE = 20;

	/**
	 * Constructor.
	 *
	 * @param DatabaseManager $db Database manager.
	 */
	public function __construct( DatabaseManager $db ) {
		$this->db = $db;

		// Flush buffer on PHP shutdown.
		register_shutdown_function( [ $this, 'flush' ] );
	}

	/**
	 * Log an informational message.
	 *
	 * @param string               $message The log message.
	 * @param string               $context Context identifier (e.g., 'rollback', 'update').
	 * @param array<string, mixed> $data    Additional structured data.
	 *
	 * @return void
	 */
	public function info( string $message, string $context = 'general', array $data = [] ): void {
		$this->log( 'info', $message, $context, $data );
	}

	/**
	 * Log a warning message.
	 *
	 * @param string               $message The log message.
	 * @param string               $context Context identifier.
	 * @param array<string, mixed> $data    Additional structured data.
	 *
	 * @return void
	 */
	public function warning( string $message, string $context = 'general', array $data = [] ): void {
		$this->log( 'warning', $message, $context, $data );
	}

	/**
	 * Log an error message.
	 *
	 * @param string               $message The log message.
	 * @param string               $context Context identifier.
	 * @param array<string, mixed> $data    Additional structured data.
	 *
	 * @return void
	 */
	public function error( string $message, string $context = 'general', array $data = [] ): void {
		$this->log( 'error', $message, $context, $data );

		// Errors are immediately flushed (don't buffer critical failures).
		$this->flush();
	}

	/**
	 * Log a debug message (only when WP_DEBUG is active).
	 *
	 * @param string               $message The log message.
	 * @param string               $context Context identifier.
	 * @param array<string, mixed> $data    Additional structured data.
	 *
	 * @return void
	 */
	public function debug( string $message, string $context = 'general', array $data = [] ): void {
		if ( ! ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			return;
		}

		$this->log( 'debug', $message, $context, $data );
	}

	/**
	 * Log a critical message.
	 *
	 * @param string               $message The log message.
	 * @param string               $context Context identifier.
	 * @param array<string, mixed> $data    Additional structured data.
	 *
	 * @return void
	 */
	public function critical( string $message, string $context = 'general', array $data = [] ): void {
		$this->log( 'critical', $message, $context, $data );
		$this->flush();
	}

	/**
	 * Core log method.
	 *
	 * @param string               $level   Log level.
	 * @param string               $message Log message.
	 * @param string               $context Context identifier.
	 * @param array<string, mixed> $data    Additional structured data.
	 *
	 * @return void
	 */
	private function log( string $level, string $message, string $context, array $data ): void {
		$entry = [
			'level'      => $level,
			'context'    => $context,
			'message'    => $message,
			'data'       => $data ? wp_json_encode( $data ) : null,
			'created_at' => current_time( 'mysql' ),
		];

		$this->buffer[] = $entry;

		if ( count( $this->buffer ) >= self::BUFFER_SIZE ) {
			$this->flush();
		}
	}

	/**
	 * Flush buffered log entries to database.
	 *
	 * @return void
	 */
	public function flush(): void {
		if ( empty( $this->buffer ) ) {
			return;
		}

		foreach ( $this->buffer as $entry ) {
			$this->db->insert( 'logs', $entry );
		}

		$this->buffer = [];
	}

	/**
	 * Get recent log entries.
	 *
	 * @param int    $limit   Maximum entries to return.
	 * @param string $level   Filter by log level (empty = all).
	 * @param string $context Filter by context (empty = all).
	 *
	 * @return array<array<string,mixed>>
	 */
	public function getRecent( int $limit = 100, string $level = '', string $context = '' ): array {
		$where = [];

		if ( $level ) {
			$where['level'] = $level;
		}

		if ( $context ) {
			$where['context'] = $context;
		}

		return $this->db->getRows( 'logs', $where, 'created_at', 'DESC', $limit );
	}

	/**
	 * Purge log entries older than retention period.
	 *
	 * @param int $days Retention period in days.
	 *
	 * @return int Number of rows deleted.
	 */
	public function purgeOld( int $days = 30 ): int {
		global $wpdb;

		$table     = $this->db->table( 'logs' );
		$threshold = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$result = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $threshold ) );

		return is_int( $result ) ? $result : 0;
	}
}
