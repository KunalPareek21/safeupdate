<?php
/**
 * Health Endpoint.
 *
 * @package SafeUpdateAI\API\Endpoints
 */

declare(strict_types=1);

namespace SafeUpdateAI\API\Endpoints;

use SafeUpdateAI\Health\SiteHealthAnalyzer;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST endpoint for site health data.
 */
class HealthEndpoint extends AbstractEndpoint {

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
			'/health',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handleGet' ],
				'permission_callback' => [ $this, 'requireViewPermission' ],
			]
		);

		register_rest_route(
			$namespace,
			'/health/history',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handleHistory' ],
				'permission_callback' => [ $this, 'requireViewPermission' ],
			]
		);
	}

	/**
	 * GET /health — current health analysis.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleGet( WP_REST_Request $request ): WP_REST_Response {
		/** @var SiteHealthAnalyzer $analyzer */
		$analyzer = $this->container->make( SiteHealthAnalyzer::class );
		$health   = $analyzer->analyze();

		return $this->success( $health );
	}

	/**
	 * GET /health/history — health score history.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleHistory( WP_REST_Request $request ): WP_REST_Response {
		$limit = min( 90, max( 7, $this->getIntParam( $request, 'limit', 30 ) ) );

		/** @var SiteHealthAnalyzer $analyzer */
		$analyzer = $this->container->make( SiteHealthAnalyzer::class );
		$history  = $analyzer->getHistory( $limit );

		return $this->success( [ 'history' => $history ] );
	}
}
