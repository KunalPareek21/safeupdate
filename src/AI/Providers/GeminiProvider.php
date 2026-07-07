<?php
/**
 * Gemini Provider — calls the Google Gemini API.
 *
 * @package SafeUpdateAI\AI\Providers
 */

declare(strict_types=1);

namespace SafeUpdateAI\AI\Providers;

use SafeUpdateAI\AI\Contracts\AIProviderInterface;
use SafeUpdateAI\AI\DTOs\AIRequest;
use SafeUpdateAI\AI\DTOs\AIResponse;

/**
 * Google Gemini API provider.
 */
class GeminiProvider implements AIProviderInterface {

	/** @var string */
	private string $apiKey;

	/** @var string */
	private string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta';

	/** @var int */
	private int $timeout;

	/** @var string */
	private string $defaultModel;

	/**
	 * Constructor.
	 *
	 * @param string $apiKey       Google AI API key.
	 * @param string $defaultModel Default model.
	 * @param int    $timeout      Timeout in seconds.
	 */
	public function __construct( string $apiKey, string $defaultModel = 'gemini-2.0-flash', int $timeout = 30 ) {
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

		$parts = [];

		if ( $request->systemPrompt ) {
			$parts[] = [ 'text' => $request->systemPrompt . "\n\n" . $request->prompt ];
		} else {
			$parts[] = [ 'text' => $request->prompt ];
		}

		$body = [
			'contents'          => [ [ 'parts' => $parts ] ],
			'generationConfig'  => [
				'temperature'    => $request->temperature,
				'maxOutputTokens' => $request->maxTokens,
			],
		];

		$url = "{$this->baseUrl}/models/{$model}:generateContent?key={$this->apiKey}";

		$response = wp_remote_post(
			$url,
			[
				'timeout' => $this->timeout,
				'headers' => [ 'Content-Type' => 'application/json' ],
				'body'    => wp_json_encode( $body ),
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

		$content       = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
		$input_tokens  = $data['usageMetadata']['promptTokenCount'] ?? 0;
		$output_tokens = $data['usageMetadata']['candidatesTokenCount'] ?? 0;

		return AIResponse::success( $content, $model, $input_tokens, $output_tokens, $latency );
	}

	/**
	 * {@inheritdoc}
	 */
	public function testConnection(): array {
		$started = microtime( true );
		$model   = $this->defaultModel;
		$url     = "{$this->baseUrl}/models/{$model}:generateContent?key={$this->apiKey}";

		$response = wp_remote_post(
			$url,
			[
				'timeout' => 10,
				'headers' => [ 'Content-Type' => 'application/json' ],
				'body'    => wp_json_encode( [
					'contents'        => [ [ 'parts' => [ [ 'text' => 'Reply: OK' ] ] ] ],
					'generationConfig' => [ 'maxOutputTokens' => 5 ],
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
	public function getProviderId(): string { return 'gemini'; }

	/**
	 * {@inheritdoc}
	 */
	public function getDisplayName(): string { return 'Gemini (Google)'; }

	/**
	 * {@inheritdoc}
	 */
	public function getAvailableModels(): array {
		return [
			[ 'id' => 'gemini-2.5-pro-preview-05-06',   'name' => 'Gemini 2.5 Pro Preview',  'context_window' => 1000000 ],
			[ 'id' => 'gemini-2.5-flash-preview-05-20',  'name' => 'Gemini 2.5 Flash Preview', 'context_window' => 1000000 ],
			[ 'id' => 'gemini-2.0-flash',                'name' => 'Gemini 2.0 Flash',         'context_window' => 1000000 ],
		];
	}

	/**
	 * {@inheritdoc}
	 */
	public function isConfigured(): bool { return ! empty( $this->apiKey ); }
}
