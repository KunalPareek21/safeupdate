<?php
/**
 * Logs Endpoint.
 *
 * @package SafeUpdateAI\API\Endpoints
 */

declare(strict_types=1);

namespace SafeUpdateAI\API\Endpoints;

use SafeUpdateAI\Logs\LogManager;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST endpoint for log access.
 */
class LogsEndpoint extends AbstractEndpoint {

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
			'/logs',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handleList' ],
				'permission_callback' => [ $this, 'requireAdmin' ],
			]
		);
	}

	/**
	 * GET /logs — list log entries.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleList( WP_REST_Request $request ): WP_REST_Response {
		$limit   = min( 200, max( 10, $this->getIntParam( $request, 'limit', 100 ) ) );
		$level   = $this->getStringParam( $request, 'level' );
		$context = $this->getStringParam( $request, 'context' );

		// Sanitize level to known values.
		$valid_levels = [ 'debug', 'info', 'warning', 'error', 'critical' ];

		if ( $level && ! in_array( $level, $valid_levels, true ) ) {
			$level = '';
		}

		/** @var LogManager $log */
		$log     = $this->container->make( LogManager::class );
		$entries = $log->getRecent( $limit, $level, $context );

		return $this->success( [ 'logs' => $entries, 'count' => count( $entries ) ] );
	}
}
