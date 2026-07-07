<?php
/**
 * AI Provider Interface — contract for all AI provider implementations.
 *
 * @package SafeUpdateAI\AI\Contracts
 */

declare(strict_types=1);

namespace SafeUpdateAI\AI\Contracts;

use SafeUpdateAI\AI\DTOs\AIRequest;
use SafeUpdateAI\AI\DTOs\AIResponse;

/**
 * Interface that all AI providers must implement.
 *
 * Providers: OpenAI, Claude (Anthropic), Gemini, OpenRouter, Mock.
 */
interface AIProviderInterface {

	/**
	 * Send a request to the AI provider.
	 *
	 * @param AIRequest $request The request DTO.
	 *
	 * @return AIResponse The response DTO.
	 */
	public function complete( AIRequest $request ): AIResponse;

	/**
	 * Test the provider connection with the configured API key.
	 *
	 * @return array{success: bool, message: string, latency_ms: int}
	 */
	public function testConnection(): array;

	/**
	 * Get the provider's unique identifier.
	 *
	 * @return string
	 */
	public function getProviderId(): string;

	/**
	 * Get the provider's display name.
	 *
	 * @return string
	 */
	public function getDisplayName(): string;

	/**
	 * Get available models for this provider.
	 *
	 * Models are fetched dynamically where possible.
	 *
	 * @return array<array{id: string, name: string, context_window: int}>
	 */
	public function getAvailableModels(): array;

	/**
	 * Check if this provider is properly configured.
	 *
	 * @return bool
	 */
	public function isConfigured(): bool;
}
