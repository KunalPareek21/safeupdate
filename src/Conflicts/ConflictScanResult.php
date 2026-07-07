<?php
/**
 * ConflictScanResult — aggregated result of a conflict scan.
 *
 * @package SafeUpdateAI\Conflicts
 */

declare(strict_types=1);

namespace SafeUpdateAI\Conflicts;

/**
 * Value object containing all conflicts found in a single scan.
 */
class ConflictScanResult {

	/**
	 * All detected conflicts.
	 *
	 * @var array<ConflictItem>
	 */
	private array $conflicts;

	/**
	 * Constructor.
	 *
	 * @param array<ConflictItem> $conflicts All detected conflicts.
	 */
	public function __construct( array $conflicts ) {
		$this->conflicts = $conflicts;
	}

	/**
	 * Get all conflicts.
	 *
	 * @return array<ConflictItem>
	 */
	public function getConflicts(): array {
		return $this->conflicts;
	}

	/**
	 * Get conflicts filtered by severity.
	 *
	 * @param string $severity Severity level to filter by.
	 *
	 * @return array<ConflictItem>
	 */
	public function getBySeverity( string $severity ): array {
		return array_filter(
			$this->conflicts,
			fn( ConflictItem $c ) => $c->getSeverity() === $severity
		);
	}

	/**
	 * Get total conflict count.
	 *
	 * @return int
	 */
	public function getCount(): int {
		return count( $this->conflicts );
	}

	/**
	 * Check if any critical conflicts were found.
	 *
	 * @return bool
	 */
	public function hasCritical(): bool {
		return ! empty( $this->getBySeverity( 'critical' ) );
	}

	/**
	 * Get the highest severity score.
	 *
	 * @return int
	 */
	public function getHighestScore(): int {
		if ( empty( $this->conflicts ) ) {
			return 0;
		}

		return max(
			array_map(
				fn( ConflictItem $c ) => $c->getSeverityScore(),
				$this->conflicts
			)
		);
	}

	/**
	 * Convert to array for API serialization.
	 *
	 * @return array<string,mixed>
	 */
	public function toArray(): array {
		return [
			'count'          => $this->getCount(),
			'highest_score'  => $this->getHighestScore(),
			'has_critical'   => $this->hasCritical(),
			'conflicts'      => array_map( fn( ConflictItem $c ) => $c->toArray(), $this->conflicts ),
			'by_severity'    => [
				'critical' => count( $this->getBySeverity( 'critical' ) ),
				'high'     => count( $this->getBySeverity( 'high' ) ),
				'medium'   => count( $this->getBySeverity( 'medium' ) ),
				'low'      => count( $this->getBySeverity( 'low' ) ),
			],
		];
	}
}
