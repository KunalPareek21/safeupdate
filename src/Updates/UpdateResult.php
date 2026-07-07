<?php
/**
 * UpdateResult — value object for update operation results.
 *
 * @package SafeUpdateAI\Updates
 */

declare(strict_types=1);

namespace SafeUpdateAI\Updates;

/**
 * Immutable result of an update operation.
 */
class UpdateResult {

	/** @var string */
	private string $status;

	/** @var string */
	private string $message;

	/** @var array<string,mixed> */
	private array $data;

	/**
	 * @param string              $status  Status code.
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $data    Additional data.
	 */
	private function __construct( string $status, string $message, array $data = [] ) {
		$this->status  = $status;
		$this->message = $message;
		$this->data    = $data;
	}

	/** @param string $message */
	public static function success( string $message, array $data = [] ): static {
		return new static( 'success', $message, $data );
	}

	/** @param string $message */
	public static function failure( string $message, array $data = [] ): static {
		return new static( 'failure', $message, $data );
	}

	public function isSuccess(): bool { return 'success' === $this->status; }
	public function getStatus(): string { return $this->status; }
	public function getMessage(): string { return $this->message; }

	/** @return array<string,mixed> */
	public function getData(): array { return $this->data; }

	/** @return array<string,mixed> */
	public function toArray(): array {
		return [ 'status' => $this->status, 'message' => $this->message, 'data' => $this->data ];
	}
}
