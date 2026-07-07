<?php
/**
 * AI Explanation Engine — enhances native analysis with AI-powered explanations.
 *
 * @package SafeUpdateAI\AI\Services
 */

declare(strict_types=1);

namespace SafeUpdateAI\AI\Services;

use SafeUpdateAI\AI\DTOs\AIRequest;
use SafeUpdateAI\Logs\LogManager;

/**
 * Provides AI-enhanced explanations for conflicts and failures.
 *
 * This is the OPTIONAL AI layer. The plugin must function fully
 * without it. If AI fails, fallback to native explanations.
 */
class AIExplanationEngine {

	/**
	 * AI service.
	 *
	 * @var AIService
	 */
	private AIService $aiService;

	/**
	 * Log manager.
	 *
	 * @var LogManager
	 */
	private LogManager $log;

	/**
	 * Constructor.
	 *
	 * @param AIService  $aiService AI service.
	 * @param LogManager $log       Log manager.
	 */
	public function __construct( AIService $aiService, LogManager $log ) {
		$this->aiService = $aiService;
		$this->log       = $log;
	}

	/**
	 * Generate AI explanation for a plugin conflict.
	 *
	 * @param array<string,mixed> $conflict_data Conflict detection data.
	 *
	 * @return array{success: bool, explanation: string, source: string}
	 */
	public function explainConflict( array $conflict_data ): array {
		$conflict_text = sprintf(
			"Conflict Type: %s\nSeverity: %s\nPlugin A: %s\nPlugin B: %s\nDescription: %s",
			$conflict_data['conflict_type'] ?? 'unknown',
			$conflict_data['severity'] ?? 'unknown',
			$conflict_data['plugin_a'] ?? 'N/A',
			$conflict_data['plugin_b'] ?? 'N/A',
			$conflict_data['description'] ?? 'No description available.'
		);

		$request  = AIRequest::forConflictExplanation( $conflict_text );
		$response = $this->aiService->complete( $request );

		if ( $response->success ) {
			return [
				'success'     => true,
				'explanation' => $response->content,
				'source'      => 'ai',
			];
		}

		$this->log->warning( "AI conflict explanation failed: {$response->errorMessage}", 'ai' );

		return [
			'success'     => false,
			'explanation' => '',
			'source'      => 'ai_failed',
		];
	}

	/**
	 * Generate AI explanation for an update failure.
	 *
	 * @param array<string,mixed> $failure_data Update failure data.
	 *
	 * @return array{success: bool, explanation: string, source: string}
	 */
	public function explainUpdateFailure( array $failure_data ): array {
		$failure_text = sprintf(
			"Plugin: %s\nVersion From: %s\nVersion To: %s\nError: %s\nStatus: %s",
			$failure_data['entity_slug'] ?? 'unknown',
			$failure_data['version_before'] ?? 'unknown',
			$failure_data['version_after'] ?? 'unknown',
			$failure_data['error_message'] ?? 'No error message.',
			$failure_data['status'] ?? 'unknown'
		);

		$request  = AIRequest::forUpdateFailure( $failure_text );
		$response = $this->aiService->complete( $request );

		if ( $response->success ) {
			return [
				'success'     => true,
				'explanation' => $response->content,
				'source'      => 'ai',
			];
		}

		return [
			'success'     => false,
			'explanation' => '',
			'source'      => 'ai_failed',
		];
	}

	/**
	 * Generate an AI-powered site health summary.
	 *
	 * @param array<string,mixed> $health_data Site health analysis data.
	 *
	 * @return array{success: bool, summary: string, source: string}
	 */
	public function generateHealthSummary( array $health_data ): array {
		$request  = AIRequest::forHealthSummary( (string) wp_json_encode( $health_data ) );
		$response = $this->aiService->complete( $request );

		if ( $response->success ) {
			return [
				'success' => true,
				'summary' => $response->content,
				'source'  => 'ai',
			];
		}

		return [
			'success' => false,
			'summary' => '',
			'source'  => 'ai_failed',
		];
	}
}
