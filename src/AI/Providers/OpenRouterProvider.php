<?php
/**
 * OpenRouter Provider — calls the OpenRouter API (OpenAI-compatible format).
 *
 * OpenRouter provides access to 100+ models from different providers
 * through a single OpenAI-compatible endpoint.
 *
 * Differences from vanilla OpenAI:
 * - Custom base URL: https://openrouter.ai/api/v1
 * - Required headers: HTTP-Referer, X-Title
 * - 100+ models including cross-provider choices
 *
 * @see https://openrouter.ai/docs
 * @package SafeUpdateAI\AI\Providers
 */

declare(strict_types=1);

namespace SafeUpdateAI\AI\Providers;

use SafeUpdateAI\AI\Contracts\AIProviderInterface;
use SafeUpdateAI\AI\DTOs\AIRequest;
use SafeUpdateAI\AI\DTOs\AIResponse;

/**
 * OpenRouter AI provider.
 *
 * Implements OpenAI-compatible chat completions API
 * with OpenRouter-specific headers and base URL.
 */
class OpenRouterProvider implements AIProviderInterface {

	/**
	 * OpenRouter API base URL.
	 *
	 * @var string
	 */
	private const BASE_URL = 'https://openrouter.ai/api/v1';

	/**
	 * API key.
	 *
	 * @var string
	 */
	private string $apiKey;

	/**
	 * Default model slug.
	 *
	 * @var string
	 */
	private string $defaultModel;

	/**
	 * HTTP timeout in seconds.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Constructor.
	 *
	 * @param string $apiKey       OpenRouter API key (sk-or-...).
	 * @param string $defaultModel Default model (e.g. 'anthropic/claude-3-haiku').
	 * @param int    $timeout      HTTP timeout in seconds.
	 */
	public function __construct(
		string $apiKey,
		string $defaultModel = 'anthropic/claude-3-haiku',
		int    $timeout = 30
	) {
		$this->apiKey       = $apiKey;
		$this->defaultModel = $defaultModel;
		$this->timeout      = $timeout;
	}

	/**
	 * {@inheritdoc}
	 */
	public function complete( AIRequest $request ): AIResponse {
		$model   = $request->model ?: $this->defaultModel;
		$started = microtime( true );

		$messages = [];

		if ( ! empty( $request->systemPrompt ) ) {
			$messages[] = [ 'role' => 'system', 'content' => $request->systemPrompt ];
		}

		$messages[] = [ 'role' => 'user', 'content' => $request->prompt ];

		$body = [
			'model'       => $model,
			'messages'    => $messages,
			'max_tokens'  => $request->maxTokens,
			'temperature' => $request->temperature,
		];

		$response = wp_remote_post(
			self::BASE_URL . '/chat/completions',
			[
				'timeout' => $this->timeout,
				'headers' => $this->buildHeaders(),
				'body'    => wp_json_encode( $body ),
			]
		);

		$latency = (int) ( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return AIResponse::failure( $response->get_error_message(), $latency );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status ) {
			$error = $data['error']['message'] ?? "HTTP {$status}";
			return AIResponse::failure( $error, $latency );
		}

		$content       = $data['choices'][0]['message']['content'] ?? '';
		$input_tokens  = $data['usage']['prompt_tokens']     ?? 0;
		$output_tokens = $data['usage']['completion_tokens'] ?? 0;

		return AIResponse::success( $content, $model, $input_tokens, $output_tokens, $latency );
	}

	/**
	 * {@inheritdoc}
	 */
	public function testConnection(): array {
		$started = microtime( true );

		$response = wp_remote_post(
			self::BASE_URL . '/chat/completions',
			[
				'timeout' => 10,
				'headers' => $this->buildHeaders(),
				'body'    => wp_json_encode( [
					'model'    => $this->defaultModel,
					'messages' => [ [ 'role' => 'user', 'content' => 'Reply: OK' ] ],
					'max_tokens' => 5,
				] ),
			]
		);

		$latency = (int) ( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'message' => $response->get_error_message(), 'latency_ms' => $latency ];
		}

		$status = wp_remote_retrieve_response_code( $response );

		if ( 200 === $status ) {
			return [ 'success' => true, 'message' => 'OpenRouter connection successful.', 'latency_ms' => $latency ];
		}

		$data  = json_decode( wp_remote_retrieve_body( $response ), true );
		$error = $data['error']['message'] ?? "HTTP {$status}";

		return [ 'success' => false, 'message' => $error, 'latency_ms' => $latency ];
	}

	/**
	 * {@inheritdoc}
	 */
	public function getProviderId(): string {
		return 'openrouter';
	}

	/**
	 * {@inheritdoc}
	 */
	public function getDisplayName(): string {
		return 'OpenRouter';
	}

	/**
	 * {@inheritdoc}
	 *
	 * Returns a curated selection — OpenRouter supports 100+ models.
	 */
	public function getAvailableModels(): array {
		return [
			[ 'id' => 'anthropic/claude-3-haiku',            'name' => 'Claude 3 Haiku',             'context_window' => 200000 ],
			[ 'id' => 'anthropic/claude-3.5-sonnet',         'name' => 'Claude 3.5 Sonnet',          'context_window' => 200000 ],
			[ 'id' => 'openai/gpt-4o-mini',                  'name' => 'GPT-4o Mini',                'context_window' => 128000 ],
			[ 'id' => 'openai/gpt-4o',                       'name' => 'GPT-4o',                     'context_window' => 128000 ],
			[ 'id' => 'google/gemini-flash-1.5',             'name' => 'Gemini 1.5 Flash',           'context_window' => 1000000 ],
			[ 'id' => 'meta-llama/llama-3.3-70b-instruct',   'name' => 'Llama 3.3 70B',              'context_window' => 131072 ],
			[ 'id' => 'mistralai/mistral-small-3.1-24b',     'name' => 'Mistral Small 3.1',          'context_window' => 128000 ],
		];
	}

	/**
	 * {@inheritdoc}
	 */
	public function isConfigured(): bool {
		return ! empty( $this->apiKey );
	}

	/**
	 * Build HTTP headers for OpenRouter requests.
	 *
	 * OpenRouter requires HTTP-Referer and X-Title headers
	 * for rate limiting and attribution purposes.
	 *
	 * @return array<string,string>
	 */
	private function buildHeaders(): array {
		return [
			'Content-Type'  => 'application/json',
			'Authorization' => 'Bearer ' . $this->apiKey,
			'HTTP-Referer'  => get_site_url(),
			'X-Title'       => 'SafeUpdate AI WordPress Plugin',
		];
	}
}
