<?php
/**
 * Abstract Endpoint — base class for all REST endpoints.
 *
 * @package SafeUpdateAI\API\Endpoints
 */

declare(strict_types=1);

namespace SafeUpdateAI\API\Endpoints;

use SafeUpdateAI\Core\Container;
use SafeUpdateAI\Security\CapabilityManager;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Base endpoint class providing common helpers.
 */
abstract class AbstractEndpoint {

	/**
	 * Service container.
	 *
	 * @var Container
	 */
	protected Container $container;

	/**
	 * Capability manager.
	 *
	 * @var CapabilityManager
	 */
	protected CapabilityManager $capabilities;

	/**
	 * Constructor.
	 *
	 * @param Container $container Service container.
	 */
	public function __construct( Container $container ) {
		$this->container    = $container;
		$this->capabilities = $container->make( CapabilityManager::class );
	}

	/**
	 * Register routes against the given namespace.
	 *
	 * @param string $namespace REST namespace.
	 *
	 * @return void
	 */
	abstract public function register( string $namespace ): void;

	/**
	 * Build a successful REST response.
	 *
	 * @param mixed $data       Response data.
	 * @param int   $status     HTTP status code.
	 *
	 * @return WP_REST_Response
	 */
	protected function success( mixed $data, int $status = 200 ): WP_REST_Response {
		return new WP_REST_Response(
			[
				'success' => true,
				'data'    => $data,
			],
			$status
		);
	}

	/**
	 * Build an error REST response.
	 *
	 * @param string $message Error message.
	 * @param int    $status  HTTP status code.
	 * @param string $code    Error code.
	 *
	 * @return WP_REST_Response
	 */
	protected function error( string $message, int $status = 400, string $code = 'error' ): WP_REST_Response {
		return new WP_REST_Response(
			[
				'success' => false,
				'code'    => $code,
				'message' => $message,
			],
			$status
		);
	}

	/**
	 * Standard permission check: must be logged-in admin.
	 *
	 * @return bool|\WP_Error
	 */
	protected function requireAdmin(): bool|\WP_Error {
		return $this->capabilities->checkRestPermission( CapabilityManager::CAP_MANAGE );
	}

	/**
	 * Permission check: must be able to install/update plugins.
	 *
	 * @return bool|\WP_Error
	 */
	protected function requireUpdatePermission(): bool|\WP_Error {
		return $this->capabilities->checkRestPermission( CapabilityManager::CAP_UPDATE );
	}

	/**
	 * Permission check: view-only (install_plugins capability).
	 *
	 * @return bool|\WP_Error
	 */
	protected function requireViewPermission(): bool|\WP_Error {
		return $this->capabilities->checkRestPermission( CapabilityManager::CAP_VIEW );
	}

	/**
	 * Safely get an integer parameter from a request.
	 *
	 * @param WP_REST_Request $request   REST request.
	 * @param string          $param     Parameter name.
	 * @param int             $default   Default value.
	 *
	 * @return int
	 */
	protected function getIntParam( WP_REST_Request $request, string $param, int $default = 0 ): int {
		return (int) ( $request->get_param( $param ) ?? $default );
	}

	/**
	 * Safely get a string parameter from a request.
	 *
	 * @param WP_REST_Request $request  REST request.
	 * @param string          $param    Parameter name.
	 * @param string          $default  Default value.
	 *
	 * @return string
	 */
	protected function getStringParam( WP_REST_Request $request, string $param, string $default = '' ): string {
		$value = $request->get_param( $param );
		return is_string( $value ) ? sanitize_text_field( $value ) : $default;
	}
}
