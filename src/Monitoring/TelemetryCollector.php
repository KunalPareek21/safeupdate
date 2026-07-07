<?php
/**
 * Telemetry Collector — tracks plugin and update events.
 *
 * @package SafeUpdateAI\Monitoring
 */

declare(strict_types=1);

namespace SafeUpdateAI\Monitoring;

use SafeUpdateAI\Database\DatabaseManager;
use SafeUpdateAI\Logs\LogManager;

/**
 * Collects telemetry events from WordPress hooks.
 *
 * All data is stored locally — no external telemetry services.
 */
class TelemetryCollector {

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
	 * Record plugin activation event.
	 *
	 * @param string $plugin       Plugin file.
	 * @param bool   $network_wide Network-wide activation.
	 *
	 * @return void
	 */
	public function onPluginActivated( string $plugin, bool $network_wide ): void {
		$this->log->info( "Plugin activated: {$plugin}", 'telemetry', [ 'network_wide' => $network_wide ] );
	}

	/**
	 * Record plugin deactivation event.
	 *
	 * @param string $plugin       Plugin file.
	 * @param bool   $network_wide Network-wide deactivation.
	 *
	 * @return void
	 */
	public function onPluginDeactivated( string $plugin, bool $network_wide ): void {
		$this->log->info( "Plugin deactivated: {$plugin}", 'telemetry', [ 'network_wide' => $network_wide ] );
	}

	/**
	 * Record upgrader completion event.
	 *
	 * @param \WP_Upgrader        $upgrader   Upgrader instance.
	 * @param array<string,mixed> $hook_extra Extra data.
	 *
	 * @return void
	 */
	public function onUpgraderComplete( \WP_Upgrader $upgrader, array $hook_extra ): void {
		$type = $hook_extra['type'] ?? 'unknown';
		$action = $hook_extra['action'] ?? 'unknown';

		$this->log->info(
			"Upgrader completed: type={$type}, action={$action}",
			'telemetry',
			$hook_extra
		);
	}

	/**
	 * Record a detailed upgrader event.
	 *
	 * @param \WP_Upgrader        $upgrader   Upgrader instance.
	 * @param array<string,mixed> $hook_extra Extra data.
	 *
	 * @return void
	 */
	public function recordUpgraderEvent( \WP_Upgrader $upgrader, array $hook_extra ): void {
		$type    = $hook_extra['type'] ?? 'unknown';
		$action  = $hook_extra['action'] ?? 'unknown';
		$plugins = $hook_extra['plugins'] ?? [];
		$themes  = $hook_extra['themes'] ?? [];

		$entity_type = 'plugin';
		$entities    = [];

		if ( 'plugin' === $type ) {
			$entities = (array) $plugins;
		} elseif ( 'theme' === $type ) {
			$entity_type = 'theme';
			$entities    = (array) $themes;
		} elseif ( 'core' === $type ) {
			$entity_type = 'core';
			$entities    = [ 'wordpress-core' ];
		}

		foreach ( $entities as $entity ) {
			$this->db->insert(
				'update_events',
				[
					'entity_type' => $entity_type,
					'entity_slug' => $entity,
					'status'      => 'completed',
					'started_at'  => current_time( 'mysql' ),
					'completed_at' => current_time( 'mysql' ),
					'created_at'  => current_time( 'mysql' ),
				]
			);
		}
	}

	/**
	 * Track fatal error handler state.
	 *
	 * @param bool $enabled Whether fatal error handler is enabled.
	 *
	 * @return void
	 */
	public function onFatalErrorHandlerEnabled( bool $enabled ): void {
		if ( ! $enabled ) {
			$this->log->warning( 'WordPress fatal error handler has been disabled.', 'telemetry' );
		}
	}
}
