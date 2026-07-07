<?php
/**
 * Conflicts Endpoint — conflict detection results and scan trigger.
 *
 * @package SafeUpdateAI\API\Endpoints
 */

declare(strict_types=1);

namespace SafeUpdateAI\API\Endpoints;

use SafeUpdateAI\Conflicts\ConflictScanner;
use SafeUpdateAI\Services\ExplanationService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST endpoints for conflict management.
 */
class ConflictsEndpoint extends AbstractEndpoint {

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
			'/conflicts',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handleList' ],
				'permission_callback' => [ $this, 'requireViewPermission' ],
			]
		);

		register_rest_route(
			$namespace,
			'/conflicts/scan',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handleScan' ],
				'permission_callback' => [ $this, 'requireViewPermission' ],
			]
		);

		register_rest_route(
			$namespace,
			'/conflicts/(?P<id>[\\d]+)/explain',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handleExplain' ],
				'permission_callback' => [ $this, 'requireViewPermission' ],
			]
		);
	}

	/**
	 * GET /conflicts — list saved conflicts.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleList( WP_REST_Request $request ): WP_REST_Response {
		$unresolved_only = filter_var( $request->get_param( 'unresolved_only' ) ?? true, FILTER_VALIDATE_BOOLEAN );
		$limit           = min( 100, max( 1, $this->getIntParam( $request, 'limit', 50 ) ) );

		/** @var ConflictScanner $scanner */
		$scanner   = $this->container->make( ConflictScanner::class );
		$conflicts = $scanner->getSavedConflicts( $unresolved_only, $limit );

		return $this->success( [ 'conflicts' => $conflicts, 'count' => count( $conflicts ) ] );
	}

	/**
	 * POST /conflicts/scan — run a new conflict scan.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleScan( WP_REST_Request $request ): WP_REST_Response {
		/** @var ConflictScanner $scanner */
		$scanner = $this->container->make( ConflictScanner::class );
		$result  = $scanner->scan( true );

		return $this->success( $result->toArray() );
	}

	/**
	 * GET /conflicts/{id}/explain — get dual explanation for a conflict.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleExplain( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request->get_param( 'id' );

		/** @var \SafeUpdateAI\Database\DatabaseManager $db */
		$db       = $this->container->make( \SafeUpdateAI\Database\DatabaseManager::class );
		$conflict = $db->getRow( 'conflicts', [ 'id' => $id ] );

		if ( null === $conflict || ! is_array( $conflict ) ) {
			return $this->error( 'Conflict not found.', 404 );
		}

		/** @var ExplanationService $explanations */
		$explanations = $this->container->make( ExplanationService::class );
		$result       = $explanations->explainConflict( $conflict );

		return $this->success( $result );
	}
}
