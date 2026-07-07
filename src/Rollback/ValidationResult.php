<?php
/**
 * ValidationResult — value object for validation outcomes.
 *
 * @package SafeUpdateAI\Rollback
 */

declare(strict_types=1);

namespace SafeUpdateAI\Rollback;

/**
 * Immutable validation result.
 */
class ValidationResult {

	/**
	 * Whether validation passed.
	 *
	 * @var bool
	 */
	private bool $valid;

	/**
	 * Validation message.
	 *
	 * @var string
	 */
	private string $message;

	/**
	 * Private constructor.
	 *
	 * @param bool   $valid   Whether validation passed.
	 * @param string $message Validation message.
	 */
	private function __construct( bool $valid, string $message = '' ) {
		$this->valid   = $valid;
		$this->message = $message;
	}

	/**
	 * Create a valid result.
	 *
	 * @return static
	 */
	public static function valid(): static {
		return new static( true, 'Snapshot is valid.' );
	}

	/**
	 * Create an invalid result.
	 *
	 * @param string $message Error message.
	 *
	 * @return static
	 */
	public static function invalid( string $message ): static {
		return new static( false, $message );
	}

	/**
	 * Check if valid.
	 *
	 * @return bool
	 */
	public function isValid(): bool {
		return $this->valid;
	}

	/**
	 * Get the message.
	 *
	 * @return string
	 */
	public function getMessage(): string {
		return $this->message;
	}
}
