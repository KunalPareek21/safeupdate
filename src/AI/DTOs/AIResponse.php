<?php
/**
 * AI Response DTO — encapsulates an AI completion response.
 *
 * @package SafeUpdateAI\AI\DTOs
 */

declare(strict_types=1);

namespace SafeUpdateAI\AI\DTOs;

/**
 * Data Transfer Object for AI completion responses.
 */
class AIResponse {

	/**
	 * Constructor.
	 *
	 * @param bool   $success       Whether the request succeeded.
	 * @param string $content       The AI-generated content.
	 * @param string $model         Model that generated the response.
	 * @param int    $inputTokens   Input token count.
	 * @param int    $outputTokens  Output token count.
	 * @param int    $latencyMs     Request latency in milliseconds.
	 * @param string $errorMessage  Error message if failed.
	 */
	public function __construct(
		public readonly bool $success,
		public readonly string $content = '',
		public readonly string $model = '',
		public readonly int $inputTokens = 0,
		public readonly int $outputTokens = 0,
		public readonly int $latencyMs = 0,
		public readonly string $errorMessage = ''
	) {}

	/**
	 * Create a successful response.
	 *
	 * @param string $content      The generated content.
	 * @param string $model        Model used.
	 * @param int    $inputTokens  Input tokens used.
	 * @param int    $outputTokens Output tokens generated.
	 * @param int    $latencyMs    Request latency in ms.
	 *
	 * @return static
	 */
	public static function success(
		string $content,
		string $model = '',
		int $inputTokens = 0,
		int $outputTokens = 0,
		int $latencyMs = 0
	): static {
		return new static(
			success: true,
			content: $content,
			model: $model,
			inputTokens: $inputTokens,
			outputTokens: $outputTokens,
			latencyMs: $latencyMs
		);
	}

	/**
	 * Create a failed response.
	 *
	 * @param string $errorMessage Error description.
	 * @param int    $latencyMs    Request latency before failure.
	 *
	 * @return static
	 */
	public static function failure( string $errorMessage, int $latencyMs = 0 ): static {
		return new static(
			success: false,
			content: '',
			errorMessage: $errorMessage,
			latencyMs: $latencyMs
		);
	}

	/**
	 * Get total tokens used.
	 *
	 * @return int
	 */
	public function getTotalTokens(): int {
		return $this->inputTokens + $this->outputTokens;
	}

	/**
	 * Convert to array for logging/storage.
	 *
	 * @return array<string,mixed>
	 */
	public function toArray(): array {
		return [
			'success'       => $this->success,
			'content'       => $this->content,
			'model'         => $this->model,
			'input_tokens'  => $this->inputTokens,
			'output_tokens' => $this->outputTokens,
			'latency_ms'    => $this->latencyMs,
			'error'         => $this->errorMessage,
		];
	}
}
