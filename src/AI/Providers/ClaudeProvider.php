<?php
/**
 * Claude Provider — calls the Anthropic Messages API.
 *
 * @package SafeUpdateAI\AI\Providers
 */

declare(strict_types=1);

namespace SafeUpdateAI\AI\Providers;

use SafeUpdateAI\AI\Contracts\AIProviderInterface;
use SafeUpdateAI\AI\DTOs\AIRequest;
use SafeUpdateAI\AI\DTOs\AIResponse;

/**
 * Anthropic Claude API provider implementation.
 */
class ClaudeProvider implements AIProviderInterface {

	/** @var string */
	private string $apiKey;

	/** @var string */
	private string $baseUrl = 'https://api.anthropic.com/v1';

	/** @var string */
	private const API_VERSION = '2023-06-01';

	/** @var int */
	private int $timeout;

	/** @var string */
	private string $defaultModel;

	/**
	 * Constructor.
	 *
	 * @param string $apiKey       Anthropic API key.
	 * @param string $defaultModel Default model.
	 * @param int    $timeout      Request timeout seconds.
	 */
	public function __construct( string $apiKey, string $defaultModel = 'claude-3-5-haiku-latest', int $timeout = 30 ) {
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

		$body = [
			'model'      => $model,
			'max_tokens' => $request->maxTokens,
			'messages'   => [
				[ 'role' => 'user', 'content' => $request->prompt ],
			],
		];

		if ( $request->systemPrompt ) {
			$body['system'] = $request->systemPrompt;
		}

		$response = wp_remote_post(
			$this->baseUrl . '/messages',
			[
				'timeout' => $this->timeout,
				'headers' => [
					'x-api-key'         => $this->apiKey,
					'anthropic-version' => self::API_VERSION,
					'content-type'      => 'application/json',
				],
				'body' => wp_json_encode( $body ),
			]
		);

		$latency = (int) ( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return AIResponse::failure( $response->get_error_message(), $latency );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status !== 200 ) {
			$error = $data['error']['message'] ?? "HTTP {$status}";
			return AIResponse::failure( $error, $latency );
		}

		$content       = $data['content'][0]['text'] ?? '';
		$input_tokens  = $data['usage']['input_tokens'] ?? 0;
		$output_tokens = $data['usage']['output_tokens'] ?? 0;

		return AIResponse::success( $content, $model, $input_tokens, $output_tokens, $latency );
	}

	/**
	 * {@inheritdoc}
	 */
	public function testConnection(): array {
		$started = microtime( true );

		$response = wp_remote_post(
			$this->baseUrl . '/messages',
			[
				'timeout' => 10,
				'headers' => [
					'x-api-key'         => $this->apiKey,
					'anthropic-version' => self::API_VERSION,
					'content-type'      => 'application/json',
				],
				'body' => wp_json_encode( [
					'model'      => $this->defaultModel,
					'max_tokens' => 5,
					'messages'   => [ [ 'role' => 'user', 'content' => 'Reply: OK' ] ],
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

		$data  = json_decode( wp_remote_retrieve_body( $response ), true );
		$error = $data['error']['message'] ?? "HTTP {$status}";

		return [ 'success' => false, 'message' => $error, 'latency_ms' => $latency ];
	}

	/**
	 * {@inheritdoc}
	 */
	public function getProviderId(): string { return 'claude'; }

	/**
	 * {@inheritdoc}
	 */
	public function getDisplayName(): string { return 'Claude (Anthropic)'; }

	/**
	 * {@inheritdoc}
	 */
	public function getAvailableModels(): array {
		return [
			[ 'id' => 'claude-opus-4-5',         'name' => 'Claude Opus 4.5',       'context_window' => 200000 ],
			[ 'id' => 'claude-sonnet-4-5',        'name' => 'Claude Sonnet 4.5',     'context_window' => 200000 ],
			[ 'id' => 'claude-3-5-haiku-latest',  'name' => 'Claude 3.5 Haiku',      'context_window' => 200000 ],
			[ 'id' => 'claude-3-7-sonnet-latest', 'name' => 'Claude 3.7 Sonnet',     'context_window' => 200000 ],
		];
	}

	/**
	 * {@inheritdoc}
	 */
	public function isConfigured(): bool { return ! empty( $this->apiKey ); }
}
