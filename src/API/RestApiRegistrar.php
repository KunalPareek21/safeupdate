<?php
/**
 * REST API Registrar — registers all REST API routes.
 *
 * @package SafeUpdateAI\API
 */

declare(strict_types=1);

namespace SafeUpdateAI\API;

use SafeUpdateAI\Core\Container;

/**
 * Registers all SafeUpdate AI REST API routes.
 *
 * Namespace: /wp-json/safeupdate/v1/
 *
 * Routes:
 * - GET    /dashboard           — Dashboard summary data
 * - GET    /updates             — Pending updates with risk scores
 * - POST   /updates/{slug}/safe-update — Execute safe update
 * - GET    /restore-points      — List restore points
 * - POST   /restore-points      — Create restore point
 * - DELETE /restore-points/{id} — Delete restore point
 * - POST   /restore-points/{id}/rollback — Execute rollback
 * - GET    /conflicts           — List detected conflicts
 * - POST   /conflicts/scan      — Run new conflict scan
 * - GET    /health              — Site health data
 * - GET    /logs                — Event logs
 * - GET    /ai/settings         — AI settings (keys masked)
 * - POST   /ai/settings         — Update AI settings
 * - POST   /ai/test-connection  — Test AI provider connection
 * - GET    /ai/providers        — List supported AI providers
 * - GET    /ai/usage            — AI usage statistics
 * - GET    /reports/summary     — Summary report
 * - GET    /reports/updates     — Update history report
 * - GET    /reports/conflicts   — Conflict report
 * - GET    /reports/export      — Activity log export (json/csv)
 */
class RestApiRegistrar {

	/**
	 * Service container.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	private const NAMESPACE = 'safeupdate/v1';

	/**
	 * Constructor.
	 *
	 * @param Container $container Service container.
	 */
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Register all REST routes.
	 *
	 * @return void
	 */
	public function register(): void {
		$endpoints = [
			new Endpoints\DashboardEndpoint( $this->container ),
			new Endpoints\UpdatesEndpoint( $this->container ),
			new Endpoints\RestorePointsEndpoint( $this->container ),
			new Endpoints\ConflictsEndpoint( $this->container ),
			new Endpoints\HealthEndpoint( $this->container ),
			new Endpoints\LogsEndpoint( $this->container ),
			new Endpoints\AISettingsEndpoint( $this->container ),
			new Endpoints\SettingsEndpoint( $this->container ),
			new Endpoints\ReportsEndpoint( $this->container ),
		];

		foreach ( $endpoints as $endpoint ) {
			$endpoint->register( self::NAMESPACE );
		}
	}
}
