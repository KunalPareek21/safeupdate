<?php
/**
 * AI Request DTO — encapsulates an AI completion request.
 *
 * @package SafeUpdateAI\AI\DTOs
 */

declare(strict_types=1);

namespace SafeUpdateAI\AI\DTOs;

/**
 * Data Transfer Object for AI completion requests.
 */
class AIRequest {

	/**
	 * Constructor.
	 *
	 * @param string $prompt         The main prompt/query.
	 * @param string $systemPrompt   System instruction for the AI.
	 * @param string $model          Model identifier.
	 * @param int    $maxTokens      Maximum tokens in the response.
	 * @param float  $temperature    Sampling temperature (0.0-1.0).
	 * @param string $requestType    Type of request (for logging/analytics).
	 */
	public function __construct(
		public readonly string $prompt,
		public readonly string $systemPrompt = '',
		public readonly string $model = '',
		public readonly int $maxTokens = 1024,
		public readonly float $temperature = 0.3,
		public readonly string $requestType = 'explanation'
	) {}

	/**
	 * Create a conflict explanation request.
	 *
	 * @param string               $conflict_data Conflict data as string.
	 * @param array<string, mixed> $context       Additional context.
	 * @param string               $model         AI model to use.
	 *
	 * @return static
	 */
	public static function forConflictExplanation( string $conflict_data, array $context = [], string $model = '' ): static {
		$system = <<<SYSTEM
You are a WordPress plugin conflict analyst. Your job is to explain plugin conflicts in clear, non-technical language for WordPress site owners.

Guidelines:
- Be concise and practical (2-4 sentences max per explanation)
- Explain the real-world impact (what breaks on the site)
- Provide a specific actionable fix
- Do NOT use technical jargon the user won't understand
- Do NOT speculate — only explain what the data shows
- Keep your tone professional and calm
SYSTEM;

		$prompt = "Explain this WordPress plugin conflict in plain English:\n\n{$conflict_data}";

		if ( ! empty( $context ) ) {
			$prompt .= "\n\nAdditional context: " . wp_json_encode( $context );
		}

		return new static(
			prompt: $prompt,
			systemPrompt: $system,
			model: $model,
			maxTokens: 512,
			temperature: 0.2,
			requestType: 'conflict_explanation'
		);
	}

	/**
	 * Create an update failure explanation request.
	 *
	 * @param string               $failure_data Failure data.
	 * @param array<string, mixed> $context      Additional context.
	 * @param string               $model        AI model to use.
	 *
	 * @return static
	 */
	public static function forUpdateFailure( string $failure_data, array $context = [], string $model = '' ): static {
		$system = <<<SYSTEM
You are a WordPress maintenance expert. Explain update failures to site owners in plain English.

Guidelines:
- Explain what specifically went wrong (based on the data provided)
- Describe the impact on the website
- Give specific steps to resolve the issue
- Be reassuring — this is a recoverable situation
- Do NOT hallucinate error causes not present in the data
SYSTEM;

		$prompt = "Explain this WordPress update failure:\n\n{$failure_data}";

		return new static(
			prompt: $prompt,
			systemPrompt: $system,
			model: $model,
			maxTokens: 768,
			temperature: 0.2,
			requestType: 'update_failure'
		);
	}

	/**
	 * Create a site health summary request.
	 *
	 * @param string $health_data Health data JSON string.
	 * @param string $model       AI model to use.
	 *
	 * @return static
	 */
	public static function forHealthSummary( string $health_data, string $model = '' ): static {
		$system = <<<SYSTEM
You are a WordPress site health advisor. Summarize site health data in a clear executive summary.

Guidelines:
- Summarize the 3 most important issues
- Prioritize by impact (security > stability > performance)
- Give one actionable recommendation per issue
- Keep the tone positive and solution-focused
- Maximum 150 words total
SYSTEM;

		return new static(
			prompt: "Summarize this WordPress site health analysis:\n\n{$health_data}",
			systemPrompt: $system,
			model: $model,
			maxTokens: 400,
			temperature: 0.3,
			requestType: 'health_summary'
		);
	}
}
