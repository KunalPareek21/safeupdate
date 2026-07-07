<?php
/**
 * RollbackResult — value object representing rollback operation outcome.
 *
 * @package SafeUpdateAI\Rollback
 */

declare(strict_types=1);

namespace SafeUpdateAI\Rollback;

/**
 * Immutable value object representing the result of a rollback operation.
 */
class RollbackResult {

	/**
	 * Result status.
	 *
	 * @var string
	 */
	private string $status;

	/**
	 * Human-readable message.
	 *
	 * @var string
	 */
	private string $message;

	/**
	 * Completed operations list.
	 *
	 * @var array<string>
	 */
	private array $operations;

	/**
	 * Errors or warnings.
	 *
	 * @var array<string>
	 */
	private array $errors;

	/**
	 * Private constructor. Use static factory methods.
	 *
	 * @param string        $status     Result status.
	 * @param string        $message    Result message.
	 * @param array<string> $operations Completed operations.
	 * @param array<string> $errors     Errors/warnings.
	 */
	private function __construct(
		string $status,
		string $message,
		array $operations = [],
		array $errors = []
	) {
		$this->status     = $status;
		$this->message    = $message;
		$this->operations = $operations;
		$this->errors     = $errors;
	}

	/**
	 * Create a successful result.
	 *
	 * @param string        $message    Success message.
	 * @param array<string> $operations Completed operations.
	 *
	 * @return static
	 */
	public static function success( string $message, array $operations = [] ): static {
		return new static( 'success', $message, $operations );
	}

	/**
	 * Create a failure result.
	 *
	 * @param string        $message Error message.
	 * @param array<string> $errors  Error details.
	 *
	 * @return static
	 */
	public static function failure( string $message, array $errors = [] ): static {
		return new static( 'failure', $message, [], $errors );
	}

	/**
	 * Create a partial success result (some operations failed).
	 *
	 * @param string        $message    Summary message.
	 * @param array<string> $operations Completed operations.
	 * @param array<string> $errors     Errors encountered.
	 *
	 * @return static
	 */
	public static function partial( string $message, array $operations = [], array $errors = [] ): static {
		return new static( 'partial', $message, $operations, $errors );
	}

	/**
	 * Create a dry-run result.
	 *
	 * @param string        $message    Summary message.
	 * @param array<string> $operations Simulated operations.
	 * @param array<string> $warnings   Potential issues.
	 *
	 * @return static
	 */
	public static function dryRun( string $message, array $operations = [], array $warnings = [] ): static {
		return new static( 'dry_run', $message, $operations, $warnings );
	}

	/**
	 * Check if result is successful.
	 *
	 * @return bool
	 */
	public function isSuccess(): bool {
		return 'success' === $this->status;
	}

	/**
	 * Check if result is a failure.
	 *
	 * @return bool
	 */
	public function isFailure(): bool {
		return 'failure' === $this->status;
	}

	/**
	 * Get the result status.
	 *
	 * @return string
	 */
	public function getStatus(): string {
		return $this->status;
	}

	/**
	 * Get the result message.
	 *
	 * @return string
	 */
	public function getMessage(): string {
		return $this->message;
	}

	/**
	 * Get completed operations.
	 *
	 * @return array<string>
	 */
	public function getOperations(): array {
		return $this->operations;
	}

	/**
	 * Get errors/warnings.
	 *
	 * @return array<string>
	 */
	public function getErrors(): array {
		return $this->errors;
	}

	/**
	 * Convert to array for JSON serialization.
	 *
	 * @return array<string,mixed>
	 */
	public function toArray(): array {
		return [
			'status'     => $this->status,
			'message'    => $this->message,
			'operations' => $this->operations,
			'errors'     => $this->errors,
		];
	}
}
