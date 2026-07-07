<?php
/**
 * AI Settings Endpoint â€” manages AI provider configuration.
 *
 * SECURITY: API keys are NEVER returned in GET responses.
 * They are write-only from the API perspective.
 *
 * @package SafeUpdateAI\API\Endpoints
 */

declare(strict_types=1);

namespace SafeUpdateAI\API\Endpoints;

use SafeUpdateAI\AI\Services\AIProviderFactory;
use SafeUpdateAI\AI\Services\AIService;
use SafeUpdateAI\Security\EncryptedOptions;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST endpoints for AI configuration.
 *
 * Only administrators can access these endpoints.
 * API keys are encrypted at rest and NEVER exposed via API responses.
 */
class AISettingsEndpoint extends AbstractEndpoint {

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
			'/ai/settings',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'handleGetSettings' ],
					'permission_callback' => [ $this, 'requireAdmin' ],
				],
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'handleUpdateSettings' ],
					'permission_callback' => [ $this, 'requireAdmin' ],
				],
			]
		);

		register_rest_route(
			$namespace,
			'/ai/providers',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handleGetProviders' ],
				'permission_callback' => [ $this, 'requireAdmin' ],
			]
		);

		register_rest_route(
			$namespace,
			'/ai/test-connection',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handleTestConnection' ],
				'permission_callback' => [ $this, 'requireAdmin' ],
				'args'                => [
					'provider' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					],
				],
			]
		);

		register_rest_route(
			$namespace,
			'/ai/usage',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handleGetUsage' ],
				'permission_callback' => [ $this, 'requireAdmin' ],
			]
		);

		register_rest_route(
			$namespace,
			'/ai/models',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handleGetModels' ],
				'permission_callback' => [ $this, 'requireAdmin' ],
			]
		);
	}

	/**
	 * GET /ai/settings â€” returns settings WITHOUT exposing API keys.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleGetSettings( WP_REST_Request $request ): WP_REST_Response {
		$settings = get_option( 'SAFEUPDATE_settings', [] );

		/** @var EncryptedOptions $secure */
		$secure = $this->container->make( EncryptedOptions::class );

		/** @var AIProviderFactory $factory */
		$factory   = $this->container->make( AIProviderFactory::class );
		$providers = $factory->getSupportedProviders();

		// Build key status (configured = has key, but NEVER return the key).
		$key_status = [];

		foreach ( $providers as $provider ) {
			$key                          = $secure->get( "ai_key_{$provider['id']}", '' );
			$key_status[ $provider['id'] ] = [
				'configured' => ! empty( $key ),
				// Masked value for UI display â€” never the real key.
				'masked'     => ! empty( $key ) ? 'â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢' : '',
			];
		}

		return $this->success( [
			'ai_enabled'      => ! empty( $settings['ai_enabled'] ),
			'ai_provider'     => $settings['ai_provider'] ?? '',
			'ai_model'        => $settings['ai_model'] ?? '',
			'ai_daily_limit'  => (int) ( $settings['ai_daily_limit'] ?? 100 ),
			'ai_timeout'      => (int) ( $settings['ai_timeout'] ?? 30 ),
			'key_status'      => $key_status,
			'encryption_available' => $secure->isEncryptionAvailable(),
		] );
	}

	/**
	 * POST /ai/settings â€” update AI configuration.
	 *
	 * When a new API key is submitted for a provider, it is tested before
	 * being stored. If the connection test fails the key is NOT saved and
	 * an error is returned so the UI can surface a clear message.
	 *
	 * Keys are NEVER echoed back in responses.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleUpdateSettings( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->get_json_params();

		if ( ! is_array( $body ) ) {
			return $this->error( 'Invalid request body.', 400 );
		}

		/** @var EncryptedOptions $secure */
		$secure = $this->container->make( EncryptedOptions::class );

		/** @var AIProviderFactory $factory */
		$factory = $this->container->make( AIProviderFactory::class );

		$valid_providers = [ 'openai', 'claude', 'gemini', 'openrouter' ];

		// â”€â”€ Step 1: Validate any new API keys BEFORE persisting anything â”€â”€â”€â”€â”€
		// Collect keys that are new (not the masked placeholder and length > 10).
		$new_keys = [];

		foreach ( $valid_providers as $provider_id ) {
			$key_field = "api_key_{$provider_id}";

			if ( empty( $body[ $key_field ] ) ) {
				continue;
			}

			$api_key = (string) $body[ $key_field ];

			if ( $api_key === 'â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢' || strlen( $api_key ) <= 10 ) {
				continue;
			}

			$new_keys[ $provider_id ] = sanitize_text_field( $api_key );
		}

		// Test each new key before saving anything.
		if ( ! empty( $new_keys ) ) {
			foreach ( $new_keys as $provider_id => $api_key ) {
				// Temporarily store the key so the provider factory can read it,
				// then test â€” and roll back if the test fails.
				$previous_key = $secure->get( "ai_key_{$provider_id}", '' );
				$secure->set( "ai_key_{$provider_id}", $api_key );

				try {
					$provider = $factory->createProvider(
						$provider_id,
						$body['ai_model'] ?? '',
						max( 5, min( 120, (int) ( $body['ai_timeout'] ?? 10 ) ) )
					);
					$test = $provider->testConnection();
				} catch ( \Throwable $e ) {
					$test = [ 'success' => false, 'message' => $e->getMessage() ];
				}

				if ( ! ( $test['success'] ?? false ) ) {
					// Roll back the temporary key.
					if ( $previous_key ) {
						$secure->set( "ai_key_{$provider_id}", $previous_key );
					} else {
						$secure->delete( "ai_key_{$provider_id}" );
					}

					$error_message = $test['message'] ?? 'Connection test failed.';

					return $this->error(
						sprintf(
							/* translators: 1: provider name 2: error message */
							'API key validation failed for %1$s: %2$s',
							$provider_id,
							$error_message
						),
						422,
						'api_key_invalid'
					);
				}

				// Key is valid â€” it is already stored from the temp write above.
				// Nothing more to do for this provider.
			}
		}

		// â”€â”€ Step 2: Persist non-sensitive settings â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
		$settings = get_option( 'SAFEUPDATE_settings', [] );

		if ( isset( $body['ai_enabled'] ) ) {
			$settings['ai_enabled'] = (bool) $body['ai_enabled'];
		}

		if ( isset( $body['ai_provider'] ) ) {
			$settings['ai_provider'] = sanitize_key( $body['ai_provider'] );
		}

		if ( isset( $body['ai_model'] ) ) {
			$settings['ai_model'] = sanitize_text_field( $body['ai_model'] );
		}

		if ( isset( $body['ai_daily_limit'] ) ) {
			$settings['ai_daily_limit'] = max( 0, (int) $body['ai_daily_limit'] );
		}

		if ( isset( $body['ai_timeout'] ) ) {
			$settings['ai_timeout'] = max( 5, min( 120, (int) $body['ai_timeout'] ) );
		}

		update_option( 'SAFEUPDATE_settings', $settings );

		// Build a response that tells the UI which providers are now configured.
		$key_status = [];
		foreach ( $valid_providers as $provider_id ) {
			$key                           = $secure->get( "ai_key_{$provider_id}", '' );
			$key_status[ $provider_id ] = ! empty( $key );
		}

		return $this->success( [
			'message'    => empty( $new_keys )
				? 'Settings saved.'
				: 'API key verified and saved.',
			'key_status' => $key_status,
			'keys_tested' => array_keys( $new_keys ),
		] );
	}

	/**
	 * GET /ai/providers â€” list supported AI providers.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleGetProviders( WP_REST_Request $request ): WP_REST_Response {
		/** @var AIProviderFactory $factory */
		$factory   = $this->container->make( AIProviderFactory::class );
		$providers = $factory->getSupportedProviders();

		// Strip any sensitive data before sending.
		foreach ( $providers as &$provider ) {
			unset( $provider['api_key'] );
		}

		return $this->success( [ 'providers' => $providers ] );
	}

	/**
	 * POST /ai/test-connection â€” test a provider's API key.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleTestConnection( WP_REST_Request $request ): WP_REST_Response {
		$provider_id = $this->getStringParam( $request, 'provider' );

		/** @var AIService $ai */
		$ai     = $this->container->make( AIService::class );
		$result = $ai->testConnection( $provider_id );

		return $this->success( $result );
	}

	/**
	 * GET /ai/usage â€” AI usage statistics.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleGetUsage( WP_REST_Request $request ): WP_REST_Response {
		$days = max( 1, min( 90, $this->getIntParam( $request, 'days', 30 ) ) );

		/** @var AIService $ai */
		$ai    = $this->container->make( AIService::class );
		$stats = $ai->getUsageStats( $days );

		return $this->success( $stats );
	}

	/**
	 * GET /ai/models â€” get available models for a provider.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleGetModels( WP_REST_Request $request ): WP_REST_Response {
		$provider_id = $this->getStringParam( $request, 'provider' );

		/** @var AIProviderFactory $factory */
		$factory  = $this->container->make( AIProviderFactory::class );
		$provider = $factory->createProvider( $provider_id );
		$models   = $provider->getAvailableModels();

		return $this->success( [ 'provider' => $provider_id, 'models' => $models ] );
	}
}
