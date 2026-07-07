<?php
/**
 * OpenAI Provider — calls the OpenAI Chat Completions API.
 *
 * @package SafeUpdateAI\AI\Providers
 */

declare(strict_types=1);

namespace SafeUpdateAI\AI\Providers;

use SafeUpdateAI\AI\Contracts\AIProviderInterface;
use SafeUpdateAI\AI\DTOs\AIRequest;
use SafeUpdateAI\AI\DTOs\AIResponse;

/**
 * OpenAI API provider implementation.
 *
 * Supports GPT-4o, GPT-4o-mini, and any future models
 * without hardcoding model lists.
 */
class OpenAIProvider implements AIProviderInterface {

	/**
	 * API key.
	 *
	 * @var string
	 */
	private string $apiKey;

	/**
	 * API base URL.
	 *
	 * @var string
	 */
	private string $baseUrl = 'https://api.openai.com/v1';

	/**
	 * Request timeout in seconds.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Default model.
	 *
	 * @var string
	 */
	private string $defaultModel;

	/**
	 * Constructor.
	 *
	 * @param string $apiKey       OpenAI API key.
	 * @param string $defaultModel Default model to use.
	 * @param int    $timeout      Request timeout in seconds.
	 */
	public function __construct( string $apiKey, string $defaultModel = 'gpt-4o-mini', int $timeout = 30 ) {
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

		if ( $request->systemPrompt ) {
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
			$this->baseUrl . '/chat/completions',
			[
				'timeout' => $this->timeout,
				'headers' => [
					'Authorization' => 'Bearer ' . $this->apiKey,
					'Content-Type'  => 'application/json',
				],
				'body' => wp_json_encode( $body ),
			]
		);

		$latency = (int) ( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return AIResponse::failure( $response->get_error_message(), $latency );
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body_raw    = wp_remote_retrieve_body( $response );
		$data        = json_decode( $body_raw, true );

		if ( $status_code !== 200 ) {
			$error = $data['error']['message'] ?? "HTTP {$status_code}";
			return AIResponse::failure( $error, $latency );
		}

		$content      = $data['choices'][0]['message']['content'] ?? '';
		$input_tokens  = $data['usage']['prompt_tokens'] ?? 0;
		$output_tokens = $data['usage']['completion_tokens'] ?? 0;

		return AIResponse::success( $content, $model, $input_tokens, $output_tokens, $latency );
	}

	/**
	 * {@inheritdoc}
	 */
	public function testConnection(): array {
		$started = microtime( true );

		$response = wp_remote_post(
			$this->baseUrl . '/chat/completions',
			[
				'timeout' => 10,
				'headers' => [
					'Authorization' => 'Bearer ' . $this->apiKey,
					'Content-Type'  => 'application/json',
				],
				'body' => wp_json_encode( [
					'model'      => $this->defaultModel,
					'messages'   => [ [ 'role' => 'user', 'content' => 'Reply with: OK' ] ],
					'max_tokens' => 5,
				] ),
			]
		);

		$latency = (int) ( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'message' => $response->get_error_message(), 'latency_ms' => $latency ];
		}

		$status = wp_remote_retrieve_response_code( $response );

		if ( $status === 200 ) {
			return [ 'success' => true, 'message' => 'Connection successful.', 'latency_ms' => $latency ];
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$error = $body['error']['message'] ?? "HTTP {$status}";

		return [ 'success' => false, 'message' => $error, 'latency_ms' => $latency ];
	}

	/**
	 * {@inheritdoc}
	 */
	public function getProviderId(): string {
		return 'openai';
	}

	/**
	 * {@inheritdoc}
	 */
	public function getDisplayName(): string {
		return 'OpenAI';
	}

	/**
	 * {@inheritdoc}
	 */
	public function getAvailableModels(): array {
		// Curated list — model IDs are stable, do not hardcode prices or context windows
		// as these change frequently.
		return [
			[ 'id' => 'gpt-4o',         'name' => 'GPT-4o',           'context_window' => 128000 ],
			[ 'id' => 'gpt-4o-mini',    'name' => 'GPT-4o Mini',      'context_window' => 128000 ],
			[ 'id' => 'gpt-4-turbo',    'name' => 'GPT-4 Turbo',      'context_window' => 128000 ],
			[ 'id' => 'o1-mini',        'name' => 'o1 Mini',          'context_window' => 128000 ],
			[ 'id' => 'o3-mini',        'name' => 'o3 Mini',          'context_window' => 200000 ],
		];
	}

	/**
	 * {@inheritdoc}
	 */
	public function isConfigured(): bool {
		return ! empty( $this->apiKey );
	}
}
