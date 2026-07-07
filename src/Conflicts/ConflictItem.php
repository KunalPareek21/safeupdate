<?php
/**
 * ConflictItem — value object representing a single detected conflict.
 *
 * @package SafeUpdateAI\Conflicts
 */

declare(strict_types=1);

namespace SafeUpdateAI\Conflicts;

/**
 * Immutable value object for a single conflict detection result.
 */
class ConflictItem {

	/**
	 * Conflict type identifier.
	 *
	 * @var string
	 */
	private string $type;

	/**
	 * Human-readable severity label.
	 *
	 * @var string
	 */
	private string $severity;

	/**
	 * Numeric severity score (0-100).
	 *
	 * @var int
	 */
	private int $severityScore;

	/**
	 * First plugin involved (or null if not applicable).
	 *
	 * @var string|null
	 */
	private ?string $pluginA;

	/**
	 * Second plugin involved (or null if not applicable).
	 *
	 * @var string|null
	 */
	private ?string $pluginB;

	/**
	 * Human-readable description.
	 *
	 * @var string
	 */
	private string $description;

	/**
	 * Constructor.
	 *
	 * @param string      $type          Conflict type.
	 * @param string      $severity      Severity label (low/medium/high/critical).
	 * @param int         $severityScore Numeric score 0-100.
	 * @param string|null $pluginA       First plugin.
	 * @param string|null $pluginB       Second plugin.
	 * @param string      $description   Human-readable description.
	 */
	public function __construct(
		string $type,
		string $severity,
		int $severityScore,
		?string $pluginA,
		?string $pluginB,
		string $description
	) {
		$this->type          = $type;
		$this->severity      = $severity;
		$this->severityScore = $severityScore;
		$this->pluginA       = $pluginA;
		$this->pluginB       = $pluginB;
		$this->description   = $description;
	}

	/** @return string */
	public function getType(): string { return $this->type; }

	/** @return string */
	public function getSeverity(): string { return $this->severity; }

	/** @return int */
	public function getSeverityScore(): int { return $this->severityScore; }

	/** @return string|null */
	public function getPluginA(): ?string { return $this->pluginA; }

	/** @return string|null */
	public function getPluginB(): ?string { return $this->pluginB; }

	/** @return string */
	public function getDescription(): string { return $this->description; }

	/**
	 * Convert to array for serialization.
	 *
	 * @return array<string,mixed>
	 */
	public function toArray(): array {
		return [
			'type'          => $this->type,
			'severity'      => $this->severity,
			'severity_score' => $this->severityScore,
			'plugin_a'      => $this->pluginA,
			'plugin_b'      => $this->pluginB,
			'description'   => $this->description,
		];
	}
}
