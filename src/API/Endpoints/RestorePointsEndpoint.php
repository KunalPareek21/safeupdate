<?php
/**
 * Restore Points Endpoint — CRUD + rollback for restore points.
 *
 * @package SafeUpdateAI\API\Endpoints
 */

declare(strict_types=1);

namespace SafeUpdateAI\API\Endpoints;

use SafeUpdateAI\Rollback\RollbackEngine;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST endpoints for restore point management.
 */
class RestorePointsEndpoint extends AbstractEndpoint {

	/**
	 * Register routes.
	 *
	 * @param string $namespace REST namespace.
	 *
	 * @return void
	 */
	public function register( string $namespace ): void {
		// List restore points.
		register_rest_route(
			$namespace,
			'/restore-points',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'handleList' ],
					'permission_callback' => [ $this, 'requireViewPermission' ],
				],
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'handleCreate' ],
					'permission_callback' => [ $this, 'requireAdmin' ],
					'args'                => [
						'name'        => [
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						],
						'description' => [
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_textarea_field',
						],
					],
				],
			]
		);

		// Single restore point: get/delete.
		register_rest_route(
			$namespace,
			'/restore-points/(?P<id>[\\d]+)',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'handleGet' ],
					'permission_callback' => [ $this, 'requireViewPermission' ],
				],
				[
					'methods'             => 'DELETE',
					'callback'            => [ $this, 'handleDelete' ],
					'permission_callback' => [ $this, 'requireAdmin' ],
				],
			]
		);

		// Rollback to a restore point.
		register_rest_route(
			$namespace,
			'/restore-points/(?P<id>[\\d]+)/rollback',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handleRollback' ],
				'permission_callback' => [ $this, 'requireAdmin' ],
				'args'                => [
					'dry_run' => [
						'type'    => 'boolean',
						'default' => false,
					],
				],
			]
		);
	}

	/**
	 * GET /restore-points — list all active restore points.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleList( WP_REST_Request $request ): WP_REST_Response {
		$limit   = min( 50, max( 1, $this->getIntParam( $request, 'limit', 20 ) ) );
		$rollback = $this->container->make( RollbackEngine::class );

		return $this->success( $rollback->getRestorePoints( $limit ) );
	}

	/**
	 * POST /restore-points — create a new restore point.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleCreate( WP_REST_Request $request ): WP_REST_Response {
		$name        = $this->getStringParam( $request, 'name' );
		$description = $this->getStringParam( $request, 'description' );

		if ( empty( $name ) ) {
			return $this->error( 'Name is required.', 400 );
		}

		/** @var RollbackEngine $rollback */
		$rollback = $this->container->make( RollbackEngine::class );
		$id       = $rollback->createRestorePoint( $name, $description, 'manual' );

		if ( false === $id ) {
			return $this->error( 'Failed to create restore point. Check server logs.', 500 );
		}

		$point = $rollback->getRestorePoints( 1 );

		return $this->success(
			[ 'id' => $id, 'message' => 'Restore point created successfully.' ],
			201
		);
	}

	/**
	 * GET /restore-points/{id} — get a single restore point.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleGet( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request->get_param( 'id' );

		/** @var RollbackEngine $rollback */
		$rollback = $this->container->make( RollbackEngine::class );
		$point    = $rollback->getRestorePoint( $id );

		if ( null === $point ) {
			return $this->error( 'Restore point not found.', 404 );
		}

		// Decode snapshot for API response (without full plugin file list to keep response lean).
		if ( isset( $point['snapshot'] ) ) {
			$snapshot = json_decode( $point['snapshot'], true );

			if ( is_array( $snapshot ) ) {
				// Strip heavy plugin_states from API response (only include active plugins list).
				$summary_snapshot = [
					'captured_at'    => $snapshot['captured_at'] ?? '',
					'wp_version'     => $snapshot['wp_version'] ?? '',
					'php_version'    => $snapshot['php_version'] ?? '',
					'active_plugins' => $snapshot['active_plugins'] ?? [],
					'theme'          => $snapshot['theme_state']['name'] ?? '',
					'theme_version'  => $snapshot['theme_state']['version'] ?? '',
					'plugin_count'   => count( $snapshot['plugin_states'] ?? [] ),
				];

				$point['snapshot_summary'] = $summary_snapshot;
			}

			unset( $point['snapshot'] );
		}

		return $this->success( $point );
	}

	/**
	 * DELETE /restore-points/{id} — delete a restore point.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleDelete( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request->get_param( 'id' );

		/** @var RollbackEngine $rollback */
		$rollback = $this->container->make( RollbackEngine::class );

		if ( null === $rollback->getRestorePoint( $id ) ) {
			return $this->error( 'Restore point not found.', 404 );
		}

		$deleted = $rollback->deleteRestorePoint( $id );

		if ( ! $deleted ) {
			return $this->error( 'Failed to delete restore point.', 500 );
		}

		return $this->success( [ 'message' => 'Restore point deleted.' ] );
	}

	/**
	 * POST /restore-points/{id}/rollback — execute rollback.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleRollback( WP_REST_Request $request ): WP_REST_Response {
		$id      = (int) $request->get_param( 'id' );
		$dry_run = (bool) $request->get_param( 'dry_run' );

		/** @var RollbackEngine $rollback */
		$rollback = $this->container->make( RollbackEngine::class );
		$result   = $rollback->rollback( $id, $dry_run );

		$status = $result->isSuccess() ? 200 : 422;

		return new WP_REST_Response(
			[
				'success' => $result->isSuccess() || 'dry_run' === $result->getStatus() || 'partial' === $result->getStatus(),
				'data'    => $result->toArray(),
			],
			$status
		);
	}
}
