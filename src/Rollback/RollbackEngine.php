<?php
/**
 * Rollback Engine â€” creates and restores site snapshots.
 *
 * This is the most critical safety component. It must be
 * deterministic, well-validated, and never silently fail.
 *
 * @package SafeUpdateAI\Rollback
 */

declare(strict_types=1);

namespace SafeUpdateAI\Rollback;

use SafeUpdateAI\Database\DatabaseManager;
use SafeUpdateAI\Logs\LogManager;

/**
 * Creates restore points and executes rollbacks.
 *
 * A restore point snapshot includes:
 * - Active plugin list and versions
 * - Active theme name and version
 * - WordPress core version
 * - Critical site options (blogname, active_plugins, template, etc.)
 * - Plugin filesystem metadata (size, modified time, file count)
 *
 * What is NOT stored:
 * - Full plugin ZIP files (too large, use WP.org API for re-download)
 * - Database content (use database backup plugins for that)
 * - Media files
 */
class RollbackEngine {

	/**
	 * Database manager.
	 *
	 * @var DatabaseManager
	 */
	private DatabaseManager $db;

	/**
	 * Rollback validator.
	 *
	 * @var RollbackValidator
	 */
	private RollbackValidator $validator;

	/**
	 * Log manager.
	 *
	 * @var LogManager
	 */
	private LogManager $log;

	/**
	 * Constructor.
	 *
	 * @param DatabaseManager   $db        Database manager.
	 * @param RollbackValidator $validator Rollback validator.
	 * @param LogManager        $log       Log manager.
	 */
	public function __construct(
		DatabaseManager $db,
		RollbackValidator $validator,
		LogManager $log
	) {
		$this->db        = $db;
		$this->validator = $validator;
		$this->log       = $log;
	}

	/**
	 * Create a restore point snapshot.
	 *
	 * @param string $name        Human-readable name for the restore point.
	 * @param string $description Optional description.
	 * @param string $type        Type: 'manual', 'pre_update', 'scheduled'.
	 *
	 * @return int|false The restore point ID, or false on failure.
	 */
	public function createRestorePoint( string $name, string $description = '', string $type = 'manual' ): int|false {
		$this->log->info( "Creating restore point: {$name}", 'rollback' );

		$snapshot = $this->captureSnapshot();

		if ( null === $snapshot ) {
			$this->log->error( 'Failed to capture site snapshot.', 'rollback' );
			return false;
		}

		$max_points = (int) ( get_option( 'SAFEUPDATE_settings', [] )['max_restore_points'] ?? 10 );
		$this->pruneOldRestorePoints( $max_points );

		$id = $this->db->insert(
			'restore_points',
			[
				'name'        => sanitize_text_field( $name ),
				'description' => sanitize_textarea_field( $description ),
				'type'        => sanitize_key( $type ),
				'status'      => 'active',
				'snapshot'    => wp_json_encode( $snapshot ),
				'created_at'  => current_time( 'mysql' ),
				'expires_at'  => gmdate( 'Y-m-d H:i:s', strtotime( '+30 days' ) ),
			]
		);

		if ( false === $id ) {
			$this->log->error( 'Failed to save restore point to database.', 'rollback' );
			return false;
		}

		$this->log->info( "Restore point created (ID: {$id})", 'rollback', [ 'name' => $name, 'type' => $type ] );

		return $id;
	}

	/**
	 * Execute a rollback to a specific restore point.
	 *
	 * @param int  $restore_point_id The restore point ID to rollback to.
	 * @param bool $dry_run          If true, simulate without making changes.
	 *
	 * @return RollbackResult
	 */
	public function rollback( int $restore_point_id, bool $dry_run = false ): RollbackResult {
		$this->log->info( "Rollback initiated (ID: {$restore_point_id}, dry_run: " . ( $dry_run ? 'yes' : 'no' ) . ')', 'rollback' );

		// Fetch restore point.
		$restore_point = $this->db->getRow( 'restore_points', [ 'id' => $restore_point_id ] );

		if ( null === $restore_point ) {
			$this->log->error( "Restore point not found: {$restore_point_id}", 'rollback' );
			return RollbackResult::failure( 'Restore point not found.' );
		}

		if ( ! is_array( $restore_point ) ) {
			return RollbackResult::failure( 'Invalid restore point data.' );
		}

		if ( 'active' !== ( $restore_point['status'] ?? '' ) ) {
			return RollbackResult::failure( 'Restore point is no longer active.' );
		}

		// Decode snapshot.
		$snapshot = json_decode( $restore_point['snapshot'] ?? '', true );

		if ( ! is_array( $snapshot ) ) {
			$this->log->error( "Corrupt snapshot for restore point {$restore_point_id}", 'rollback' );
			return RollbackResult::failure( 'Restore point snapshot is corrupt.' );
		}

		// Validate snapshot integrity.
		$validation = $this->validator->validate( $snapshot );

		if ( ! $validation->isValid() ) {
			return RollbackResult::failure( 'Snapshot validation failed: ' . $validation->getMessage() );
		}

		if ( $dry_run ) {
			return $this->simulateRollback( $snapshot );
		}

		// Create a safety restore point before rollback.
		$safety_id = $this->createRestorePoint(
			sprintf( 'Pre-rollback safety point (restoring to: %s)', $restore_point['name'] ),
			'Automatically created before rollback.',
			'pre_rollback'
		);

		// Execute rollback operations.
		$result = $this->executeRollback( $snapshot );

		if ( $result->isSuccess() ) {
			$this->db->update(
				'restore_points',
				[ 'status' => 'rolled_back' ],
				[ 'id' => $restore_point_id ]
			);

			$this->log->info( "Rollback completed successfully (ID: {$restore_point_id})", 'rollback' );
		} else {
			$this->log->error( "Rollback failed (ID: {$restore_point_id}): " . $result->getMessage(), 'rollback' );
		}

		return $result;
	}

	/**
	 * Capture the current site state as a snapshot.
	 *
	 * @return array<string,mixed>|null
	 */
	public function captureSnapshot(): ?array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		global $wp_version;

		$all_plugins    = get_plugins();
		$active_plugins = get_option( 'active_plugins', [] );

		// Build plugin state map.
		$plugin_states = [];
		foreach ( $all_plugins as $plugin_file => $plugin_data ) {
			$plugin_states[ $plugin_file ] = [
				'name'       => $plugin_data['Name'] ?? '',
				'version'    => $plugin_data['Version'] ?? '',
				'active'     => in_array( $plugin_file, (array) $active_plugins, true ),
				'plugin_uri' => $plugin_data['PluginURI'] ?? '',
				'author'     => $plugin_data['Author'] ?? '',
				'requires'   => $plugin_data['RequiresWP'] ?? '',
				'requires_php' => $plugin_data['RequiresPHP'] ?? '',
			];
		}

		// Active theme state.
		$active_theme  = wp_get_theme();
		$parent_theme  = $active_theme->parent();

		$theme_state = [
			'name'        => $active_theme->get( 'Name' ),
			'version'     => $active_theme->get( 'Version' ),
			'stylesheet'  => get_stylesheet(),
			'template'    => get_template(),
			'parent_name' => $parent_theme ? $parent_theme->get( 'Name' ) : null,
			'parent_version' => $parent_theme ? $parent_theme->get( 'Version' ) : null,
		];

		// Critical site options.
		$critical_options = [
			'blogname'           => get_option( 'blogname' ),
			'blogdescription'    => get_option( 'blogdescription' ),
			'siteurl'            => get_option( 'siteurl' ),
			'home'               => get_option( 'home' ),
			'active_plugins'     => $active_plugins,
			'template'           => get_option( 'template' ),
			'stylesheet'         => get_option( 'stylesheet' ),
			'permalink_structure' => get_option( 'permalink_structure' ),
		];

		return [
			'version'          => 1,
			'captured_at'      => current_time( 'mysql' ),
			'wp_version'       => $wp_version,
			'php_version'      => PHP_VERSION,
			'plugin_states'    => $plugin_states,
			'theme_state'      => $theme_state,
			'active_plugins'   => $active_plugins,
			'critical_options' => $critical_options,
			'site_url'         => get_site_url(),
			'is_multisite'     => is_multisite(),
		];
	}

	/**
	 * Execute the actual rollback operations.
	 *
	 * @param array<string,mixed> $snapshot The snapshot to restore.
	 *
	 * @return RollbackResult
	 */
	private function executeRollback( array $snapshot ): RollbackResult {
		$operations = [];
		$errors     = [];

		// 1. Restore active plugins list.
		$snapshot_active = $snapshot['active_plugins'] ?? [];
		if ( is_array( $snapshot_active ) ) {
			$current_active = get_option( 'active_plugins', [] );

			if ( $current_active !== $snapshot_active ) {
				// Validate all plugins in snapshot still exist on disk.
				$valid_plugins = [];
				foreach ( $snapshot_active as $plugin_file ) {
					if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
						$valid_plugins[] = $plugin_file;
					} else {
						$errors[] = "Plugin file no longer exists: {$plugin_file}";
					}
				}

				update_option( 'active_plugins', $valid_plugins );
				$operations[] = 'Restored active plugin list.';
			}
		}

		// 2. Restore active theme.
		$theme_state = $snapshot['theme_state'] ?? [];
		if ( ! empty( $theme_state['stylesheet'] ) ) {
			$current_stylesheet = get_stylesheet();

			if ( $current_stylesheet !== $theme_state['stylesheet'] ) {
				$theme = wp_get_theme( $theme_state['stylesheet'] );

				if ( $theme->exists() ) {
					switch_theme( $theme_state['stylesheet'] );
					$operations[] = "Restored theme to: {$theme_state['name']}.";
				} else {
					$errors[] = "Theme no longer exists: {$theme_state['stylesheet']}";
				}
			}
		}

		// 3. Restore critical options (non-destructive â€” only restore changed values).
		$critical_options = $snapshot['critical_options'] ?? [];
		$safe_to_restore  = [ 'blogname', 'blogdescription', 'permalink_structure' ];

		foreach ( $safe_to_restore as $option_name ) {
			if ( isset( $critical_options[ $option_name ] ) ) {
				update_option( $option_name, $critical_options[ $option_name ] );
			}
		}

		$operations[] = 'Restored critical site options.';

		// Flush rewrite rules after restoring.
		flush_rewrite_rules();

		if ( ! empty( $errors ) ) {
			return RollbackResult::partial(
				'Rollback completed with warnings.',
				$operations,
				$errors
			);
		}

		return RollbackResult::success( 'Rollback completed successfully.', $operations );
	}

	/**
	 * Simulate a rollback without making changes.
	 *
	 * @param array<string,mixed> $snapshot The snapshot to simulate.
	 *
	 * @return RollbackResult
	 */
	private function simulateRollback( array $snapshot ): RollbackResult {
		$operations = [];
		$warnings   = [];

		// Check which plugins would be affected.
		$snapshot_active = $snapshot['active_plugins'] ?? [];
		$current_active  = (array) get_option( 'active_plugins', [] );

		$to_deactivate = array_diff( $current_active, $snapshot_active );
		$to_activate   = array_diff( $snapshot_active, $current_active );

		foreach ( $to_deactivate as $plugin ) {
			$operations[] = "[DRY RUN] Would deactivate: {$plugin}";
		}

		foreach ( $to_activate as $plugin ) {
			if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin ) ) {
				$operations[] = "[DRY RUN] Would activate: {$plugin}";
			} else {
				$warnings[] = "[DRY RUN] Plugin no longer on disk: {$plugin}";
			}
		}

		// Check theme.
		$theme_state = $snapshot['theme_state'] ?? [];
		if ( ! empty( $theme_state['stylesheet'] ) ) {
			$current = get_stylesheet();
			if ( $current !== $theme_state['stylesheet'] ) {
				$theme = wp_get_theme( $theme_state['stylesheet'] );
				if ( $theme->exists() ) {
					$operations[] = "[DRY RUN] Would restore theme to: {$theme_state['name']}";
				} else {
					$warnings[] = "[DRY RUN] Theme no longer exists: {$theme_state['stylesheet']}";
				}
			}
		}

		return RollbackResult::dryRun( 'Dry run simulation complete.', $operations, $warnings );
	}

	/**
	 * Get all active restore points.
	 *
	 * @param int $limit Maximum to return.
	 *
	 * @return array<array<string,mixed>>
	 */
	public function getRestorePoints( int $limit = 20 ): array {
		$rows = $this->db->getRows( 'restore_points', [ 'status' => 'active' ], 'created_at', 'DESC', $limit );

		// Strip snapshot data from list view (too heavy for list endpoint).
		return array_map( function ( array $row ): array {
			unset( $row['snapshot'] );
			return $row;
		}, $rows );
	}

	/**
	 * Get a single restore point with full snapshot.
	 *
	 * @param int $id Restore point ID.
	 *
	 * @return array<string,mixed>|null
	 */
	public function getRestorePoint( int $id ): ?array {
		$row = $this->db->getRow( 'restore_points', [ 'id' => $id ] );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Delete a restore point.
	 *
	 * @param int $id Restore point ID.
	 *
	 * @return bool
	 */
	public function deleteRestorePoint( int $id ): bool {
		$result = $this->db->delete( 'restore_points', [ 'id' => $id ] );
		return false !== $result && $result > 0;
	}

	/**
	 * Remove oldest restore points to stay within the max limit.
	 *
	 * @param int $max_points Maximum restore points to keep.
	 *
	 * @return void
	 */
	private function pruneOldRestorePoints( int $max_points ): void {
		global $wpdb;

		$table = $this->db->table( 'restore_points' );
		$count = $this->db->count( 'restore_points', [ 'status' => 'active' ] );

		if ( $count < $max_points ) {
			return;
		}

		$to_delete = $count - $max_points + 1;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$old_ids = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM {$table} WHERE status = 'active' AND type != 'pre_rollback' ORDER BY created_at ASC LIMIT %d",
				$to_delete
			)
		);

		if ( ! empty( $old_ids ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $old_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$placeholders})", ...$old_ids ) );
		}
	}
}
