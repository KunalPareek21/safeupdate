<?php
/**
 * AI Provider Factory â€” creates and returns provider instances.
 *
 * @package SafeUpdateAI\AI\Services
 */

declare(strict_types=1);

namespace SafeUpdateAI\AI\Services;

use SafeUpdateAI\AI\Contracts\AIProviderInterface;
use SafeUpdateAI\AI\Providers\ClaudeProvider;
use SafeUpdateAI\AI\Providers\GeminiProvider;
use SafeUpdateAI\AI\Providers\MockProvider;
use SafeUpdateAI\AI\Providers\OpenAIProvider;
use SafeUpdateAI\AI\Providers\OpenRouterProvider;
use SafeUpdateAI\Logs\LogManager;
use SafeUpdateAI\Security\EncryptedOptions;

/**
 * Factory for creating AI provider instances.
 *
 * Reads configuration from encrypted settings.
 * API keys are NEVER exposed to frontend or logs.
 */
class AIProviderFactory {

	/**
	 * Encrypted options storage.
	 *
	 * @var EncryptedOptions
	 */
	private EncryptedOptions $options;

	/**
	 * Log manager.
	 *
	 * @var LogManager
	 */
	private LogManager $log;

	/**
	 * Constructor.
	 *
	 * @param EncryptedOptions $options Encrypted options.
	 * @param LogManager       $log     Log manager.
	 */
	public function __construct( EncryptedOptions $options, LogManager $log ) {
		$this->options = $options;
		$this->log     = $log;
	}

	/**
	 * Create an AI provider instance for the configured provider.
	 *
	 * @return AIProviderInterface
	 */
	public function create(): AIProviderInterface {
		$settings = get_option( 'SAFEUPDATE_settings', [] );
		$provider = $settings['ai_provider'] ?? '';
		$model    = $settings['ai_model'] ?? '';
		$timeout  = (int) ( $settings['ai_timeout'] ?? 30 );

		return $this->createProvider( $provider, $model, $timeout );
	}

	/**
	 * Create a specific provider by ID.
	 *
	 * @param string $provider_id Provider identifier.
	 * @param string $model       Model to use.
	 * @param int    $timeout     Timeout in seconds.
	 *
	 * @return AIProviderInterface
	 */
	public function createProvider( string $provider_id, string $model = '', int $timeout = 30 ): AIProviderInterface {
		$api_key = $this->options->get( "ai_key_{$provider_id}", '' );

		switch ( $provider_id ) {
			case 'openai':
				return new OpenAIProvider( $api_key, $model ?: 'gpt-4o-mini', $timeout );

			case 'claude':
				return new ClaudeProvider( $api_key, $model ?: 'claude-3-5-haiku-latest', $timeout );

			case 'gemini':
				return new GeminiProvider( $api_key, $model ?: 'gemini-2.0-flash', $timeout );

			case 'openrouter':
				return new OpenRouterProvider( $api_key, $model ?: 'anthropic/claude-3-haiku', $timeout );

			default:
				$this->log->debug( "Unknown AI provider '{$provider_id}', using mock.", 'ai' );
				return new MockProvider();
		}
	}

	/**
	 * Get a list of all supported providers with metadata.
	 *
	 * @return array<array{id: string, name: string, description: string, configured: bool}>
	 */
	public function getSupportedProviders(): array {
		$providers = [
			[
				'id'          => 'openai',
				'name'        => 'OpenAI',
				'description' => 'GPT-4o, GPT-4o Mini, and more.',
				'logo'        => 'openai',
				'docs_url'    => 'https://platform.openai.com/api-keys',
			],
			[
				'id'          => 'claude',
				'name'        => 'Claude (Anthropic)',
				'description' => 'Claude Opus, Sonnet, and Haiku models.',
				'logo'        => 'anthropic',
				'docs_url'    => 'https://console.anthropic.com/settings/keys',
			],
			[
				'id'          => 'gemini',
				'name'        => 'Gemini (Google)',
				'description' => 'Gemini 2.5 Pro, Flash, and more.',
				'logo'        => 'google',
				'docs_url'    => 'https://aistudio.google.com/app/apikey',
			],
			[
				'id'          => 'openrouter',
				'name'        => 'OpenRouter',
				'description' => 'Access 200+ models via unified API.',
				'logo'        => 'openrouter',
				'docs_url'    => 'https://openrouter.ai/keys',
			],
		];

		// Check which providers have API keys configured.
		foreach ( $providers as &$provider ) {
			$key                   = $this->options->get( "ai_key_{$provider['id']}", '' );
			$provider['configured'] = ! empty( $key );
		}

		return $providers;
	}
}
