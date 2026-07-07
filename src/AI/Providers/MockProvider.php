<?php
/**
 * Mock Provider — used in tests and when no AI is configured.
 *
 * @package SafeUpdateAI\AI\Providers
 */

declare(strict_types=1);

namespace SafeUpdateAI\AI\Providers;

use SafeUpdateAI\AI\Contracts\AIProviderInterface;
use SafeUpdateAI\AI\DTOs\AIRequest;
use SafeUpdateAI\AI\DTOs\AIResponse;

/**
 * Mock AI provider for testing and development.
 *
 * Returns deterministic responses without making real API calls.
 */
class MockProvider implements AIProviderInterface {

	/**
	 * {@inheritdoc}
	 */
	public function complete( AIRequest $request ): AIResponse {
		return AIResponse::success(
			content: '[Mock AI Response] This is a test response. Configure a real AI provider in SafeUpdate AI Settings.',
			model: 'mock',
			inputTokens: 10,
			outputTokens: 25,
			latencyMs: 5
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function testConnection(): array {
		return [ 'success' => true, 'message' => 'Mock provider always succeeds.', 'latency_ms' => 1 ];
	}

	/**
	 * {@inheritdoc}
	 */
	public function getProviderId(): string { return 'mock'; }

	/**
	 * {@inheritdoc}
	 */
	public function getDisplayName(): string { return 'Mock (Testing)'; }

	/**
	 * {@inheritdoc}
	 */
	public function getAvailableModels(): array {
		return [ [ 'id' => 'mock', 'name' => 'Mock Model', 'context_window' => 8000 ] ];
	}

	/**
	 * {@inheritdoc}
	 */
	public function isConfigured(): bool { return true; }
}
