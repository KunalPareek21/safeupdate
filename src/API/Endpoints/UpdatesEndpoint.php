<?php
/**
 * Updates Endpoint — pending updates list + safe update execution.
 *
 * @package SafeUpdateAI\API\Endpoints
 */

declare(strict_types=1);

namespace SafeUpdateAI\API\Endpoints;

use SafeUpdateAI\Updates\UpdateOrchestrator;
use SafeUpdateAI\Updates\UpdateRiskAnalyzer;
use SafeUpdateAI\Updates\UpdateSimulator;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST endpoints for update management.
 */
class UpdatesEndpoint extends AbstractEndpoint {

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
			'/updates',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handleListUpdates' ],
				'permission_callback' => [ $this, 'requireViewPermission' ],
			]
		);

		register_rest_route(
			$namespace,
			'/updates/history',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handleHistory' ],
				'permission_callback' => [ $this, 'requireViewPermission' ],
			]
		);

		register_rest_route(
			$namespace,
			'/updates/simulate',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handleSimulate' ],
				'permission_callback' => [ $this, 'requireUpdatePermission' ],
				'args'                => [
					'slug' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'type' => [
						'type'    => 'string',
						'default' => 'plugin',
						'enum'    => [ 'plugin', 'theme', 'core' ],
					],
				],
			]
		);

		register_rest_route(
			$namespace,
			'/updates/safe-update',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handleSafeUpdate' ],
				'permission_callback' => [ $this, 'requireUpdatePermission' ],
				'args'                => [
					'slug'         => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'create_point' => [
						'type'    => 'boolean',
						'default' => true,
					],
					'simulate'     => [
						'type'    => 'boolean',
						'default' => true,
					],
				],
			]
		);
	}

	/**
	 * GET /updates — list pending updates with risk scores.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleListUpdates( WP_REST_Request $request ): WP_REST_Response {
		// Force refresh update transients to get latest data.
		wp_update_plugins();
		wp_update_themes();

		/** @var UpdateRiskAnalyzer $analyzer */
		$analyzer = $this->container->make( UpdateRiskAnalyzer::class );
		$updates  = $analyzer->analyzeAllPendingUpdates();

		return $this->success( [
			'updates' => $updates,
			'count'   => count( $updates ),
		] );
	}

	/**
	 * GET /updates/history — update event history.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleHistory( WP_REST_Request $request ): WP_REST_Response {
		$limit = min( 100, max( 1, $this->getIntParam( $request, 'limit', 50 ) ) );

		/** @var UpdateOrchestrator $orchestrator */
		$orchestrator = $this->container->make( UpdateOrchestrator::class );
		$history      = $orchestrator->getUpdateHistory( $limit );

		return $this->success( [ 'history' => $history, 'count' => count( $history ) ] );
	}

	/**
	 * POST /updates/simulate — simulate an update.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleSimulate( WP_REST_Request $request ): WP_REST_Response {
		$slug = $this->getStringParam( $request, 'slug' );
		$type = $this->getStringParam( $request, 'type', 'plugin' );

		/** @var UpdateSimulator $simulator */
		$simulator = $this->container->make( UpdateSimulator::class );
		$result    = $simulator->simulate( $slug, $type );

		return $this->success( $result );
	}

	/**
	 * POST /updates/safe-update — execute a safe update.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleSafeUpdate( WP_REST_Request $request ): WP_REST_Response {
		$slug         = $this->getStringParam( $request, 'slug' );
		$create_point = (bool) $request->get_param( 'create_point' );
		$simulate     = (bool) $request->get_param( 'simulate' );

		if ( empty( $slug ) ) {
			return $this->error( 'Plugin slug is required.', 400 );
		}

		/** @var UpdateOrchestrator $orchestrator */
		$orchestrator = $this->container->make( UpdateOrchestrator::class );
		$result       = $orchestrator->safeUpdatePlugin( $slug, $create_point, $simulate );

		$status = $result->isSuccess() ? 200 : 422;

		return new WP_REST_Response(
			[
				'success' => $result->isSuccess(),
				'data'    => $result->toArray(),
			],
			$status
		);
	}
}
