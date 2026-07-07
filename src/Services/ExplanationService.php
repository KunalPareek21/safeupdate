<?php
/**
 * Explanation Service â€” dual engine: native + optional AI.
 *
 * @package SafeUpdateAI\Services
 */

declare(strict_types=1);

namespace SafeUpdateAI\Services;

use SafeUpdateAI\AI\Services\AIExplanationEngine;
use SafeUpdateAI\Security\EncryptedOptions;

/**
 * Orchestrates the dual explanation system.
 *
 * Always provides native explanation (from NativeExplanationEngine).
 * Optionally enhances with AI explanation if configured.
 *
 * The plugin MUST work fully without AI.
 */
class ExplanationService {

	/**
	 * Native explanation engine.
	 *
	 * @var NativeExplanationEngine
	 */
	private NativeExplanationEngine $native;

	/**
	 * AI explanation engine.
	 *
	 * @var AIExplanationEngine
	 */
	private AIExplanationEngine $aiEngine;

	/**
	 * Encrypted options.
	 *
	 * @var EncryptedOptions
	 */
	private EncryptedOptions $options;

	/**
	 * Constructor.
	 *
	 * @param NativeExplanationEngine $native   Native engine.
	 * @param AIExplanationEngine     $aiEngine AI engine.
	 * @param EncryptedOptions        $options  Encrypted options.
	 */
	public function __construct(
		NativeExplanationEngine $native,
		AIExplanationEngine $aiEngine,
		EncryptedOptions $options
	) {
		$this->native   = $native;
		$this->aiEngine = $aiEngine;
		$this->options  = $options;
	}

	/**
	 * Get full explanation for a conflict (native + optional AI).
	 *
	 * @param array<string,mixed> $conflict_data Conflict data.
	 *
	 * @return array<string,mixed>
	 */
	public function explainConflict( array $conflict_data ): array {
		// Always run native analysis.
		$native = $this->native->explainConflict( $conflict_data );

		$result = [
			'native_analysis' => $native,
			'ai_insights'     => null,
			'ai_available'    => $this->isAIEnabled(),
		];

		// Optionally add AI insights.
		if ( $this->isAIEnabled() ) {
			$ai = $this->aiEngine->explainConflict( $conflict_data );

			if ( $ai['success'] ) {
				$result['ai_insights'] = [
					'explanation' => $ai['explanation'],
					'source'      => 'ai',
				];
			}
		}

		return $result;
	}

	/**
	 * Get full explanation for an update failure.
	 *
	 * @param array<string,mixed> $failure_data Failure data.
	 *
	 * @return array<string,mixed>
	 */
	public function explainUpdateFailure( array $failure_data ): array {
		$native = $this->native->explainUpdateFailure( $failure_data );

		$result = [
			'native_analysis' => $native,
			'ai_insights'     => null,
			'ai_available'    => $this->isAIEnabled(),
		];

		if ( $this->isAIEnabled() ) {
			$ai = $this->aiEngine->explainUpdateFailure( $failure_data );

			if ( $ai['success'] ) {
				$result['ai_insights'] = [
					'explanation' => $ai['explanation'],
					'source'      => 'ai',
				];
			}
		}

		return $result;
	}

	/**
	 * Check if AI is enabled and configured.
	 *
	 * @return bool
	 */
	public function isAIEnabled(): bool {
		$settings = get_option( 'SAFEUPDATE_settings', [] );
		return ! empty( $settings['ai_enabled'] ) && ! empty( $settings['ai_provider'] );
	}
}
