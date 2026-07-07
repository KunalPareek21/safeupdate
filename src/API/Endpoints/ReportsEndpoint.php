<?php
/**
 * Reports Endpoint — REST routes for report generation and data export.
 *
 * Routes:
 * - GET  /reports/summary          — Summary report (health, conflicts, activity)
 * - GET  /reports/updates?days=30  — Update history report
 * - GET  /reports/conflicts        — Conflict report grouped by severity
 * - GET  /reports/export?format=csv&limit=1000 — Activity log export
 *
 * @package SafeUpdateAI\API\Endpoints
 */

declare(strict_types=1);

namespace SafeUpdateAI\API\Endpoints;

use SafeUpdateAI\Reports\ReportGenerator;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST endpoints for report generation and activity export.
 */
class ReportsEndpoint extends AbstractEndpoint {

	/**
	 * Register routes.
	 *
	 * @param string $namespace REST namespace.
	 * @return void
	 */
	public function register( string $namespace ): void {
		register_rest_route(
			$namespace,
			'/reports/summary',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'getSummary' ],
				'permission_callback' => [ $this, 'requireAdmin' ],
			]
		);

		register_rest_route(
			$namespace,
			'/reports/updates',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'getUpdateHistory' ],
				'permission_callback' => [ $this, 'requireAdmin' ],
				'args'                => [
					'days' => [
						'type'              => 'integer',
						'default'           => 30,
						'minimum'           => 1,
						'maximum'           => 365,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);

		register_rest_route(
			$namespace,
			'/reports/conflicts',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'getConflictReport' ],
				'permission_callback' => [ $this, 'requireAdmin' ],
			]
		);

		register_rest_route(
			$namespace,
			'/reports/export',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'exportActivity' ],
				'permission_callback' => [ $this, 'requireAdmin' ],
				'args'                => [
					'format' => [
						'type'              => 'string',
						'default'           => 'json',
						'enum'              => [ 'json', 'csv' ],
						'sanitize_callback' => 'sanitize_key',
					],
					'limit'  => [
						'type'              => 'integer',
						'default'           => 1000,
						'minimum'           => 1,
						'maximum'           => 5000,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);
	}

	/**
	 * GET /reports/summary
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function getSummary( WP_REST_Request $request ): WP_REST_Response {
		try {
			$generator = $this->container->make( ReportGenerator::class );
			return $this->success( $generator->generateSummaryReport() );
		} catch ( \Throwable $e ) {
			return $this->error( $e->getMessage(), 500, 'report_error' );
		}
	}

	/**
	 * GET /reports/updates
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function getUpdateHistory( WP_REST_Request $request ): WP_REST_Response {
		try {
			$days      = $this->getIntParam( $request, 'days', 30 );
			$generator = $this->container->make( ReportGenerator::class );
			return $this->success( $generator->generateUpdateHistoryReport( $days ) );
		} catch ( \Throwable $e ) {
			return $this->error( $e->getMessage(), 500, 'report_error' );
		}
	}

	/**
	 * GET /reports/conflicts
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function getConflictReport( WP_REST_Request $request ): WP_REST_Response {
		try {
			$generator = $this->container->make( ReportGenerator::class );
			return $this->success( $generator->generateConflictReport() );
		} catch ( \Throwable $e ) {
			return $this->error( $e->getMessage(), 500, 'report_error' );
		}
	}

	/**
	 * GET /reports/export
	 *
	 * Streams a file download rather than a JSON API response.
	 * Supports 'json' and 'csv' formats.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return void — exits after output.
	 */
	public function exportActivity( WP_REST_Request $request ): void {
		try {
			$format    = $this->getStringParam( $request, 'format', 'json' );
			$limit     = $this->getIntParam( $request, 'limit', 1000 );
			$generator = $this->container->make( ReportGenerator::class );
			$content   = $generator->generateActivityExport( $format, $limit );

			$filename = 'safeupdate-logs-' . gmdate( 'Y-m-d' ) . '.' . $format;

			if ( 'csv' === $format ) {
				header( 'Content-Type: text/csv; charset=UTF-8' );
			} else {
				header( 'Content-Type: application/json; charset=UTF-8' );
			}

			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
			header( 'Cache-Control: no-cache, must-revalidate' );
			header( 'Pragma: no-cache' );

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $content;
			exit;

		} catch ( \Throwable $e ) {
			status_header( 500 );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo wp_json_encode( [ 'success' => false, 'message' => $e->getMessage() ] );
			exit;
		}
	}
}
