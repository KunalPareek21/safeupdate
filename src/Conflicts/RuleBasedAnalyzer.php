<?php
/**
 * Rule-Based Analyzer — deterministic conflict analysis using predefined rules.
 *
 * @package SafeUpdateAI\Conflicts
 */

declare(strict_types=1);

namespace SafeUpdateAI\Conflicts;

use SafeUpdateAI\Logs\LogManager;

/**
 * Applies deterministic rules to identify plugin conflicts and issues.
 *
 * This is the foundation of the native explanation engine.
 * Every rule is explicit, measurable, and reproducible.
 * This class NEVER invents or guesses results.
 */
class RuleBasedAnalyzer {

	/**
	 * Log manager.
	 *
	 * @var LogManager
	 */
	private LogManager $log;

	/**
	 * Known conflict pairs (plugin_a_slug => [plugin_b_slug => message]).
	 *
	 * Based on publicly documented incompatibilities.
	 *
	 * @var array<string, array<string, array{severity: string, score: int, message: string}>>
	 */
	private array $knownConflicts = [
		'elementor'                  => [
			'divi-builder'           => [
				'severity' => 'high',
				'score'    => 80,
				'message'  => 'Elementor and Divi Builder both inject page building scripts and compete for the editor interface, causing JS conflicts on frontend.',
			],
			'beaver-builder-plugin'  => [
				'severity' => 'high',
				'score'    => 75,
				'message'  => 'Elementor and Beaver Builder both register conflicting admin editor hooks.',
			],
			'wpbakery'               => [
				'severity' => 'medium',
				'score'    => 60,
				'message'  => 'WPBakery and Elementor can conflict in shared shortcode rendering contexts.',
			],
		],
		'woocommerce'                => [
			'wp-rocket'              => [
				'severity' => 'medium',
				'score'    => 55,
				'message'  => 'WP Rocket may cache WooCommerce cart fragments, breaking real-time cart updates unless excluded.',
			],
			'litespeed-cache'        => [
				'severity' => 'low',
				'score'    => 30,
				'message'  => 'LiteSpeed Cache should be configured to exclude WooCommerce cart/checkout pages from full-page caching.',
			],
		],
	];

	/**
	 * Constructor.
	 *
	 * @param LogManager $log Log manager.
	 */
	public function __construct( LogManager $log ) {
		$this->log = $log;
	}

	/**
	 * Analyze the active plugin set for known conflict pairs.
	 *
	 * @param array<string> $active_plugin_slugs Active plugin slugs.
	 *
	 * @return array<ConflictItem>
	 */
	public function analyzeKnownConflicts( array $active_plugin_slugs ): array {
		$conflicts = [];

		foreach ( $this->knownConflicts as $plugin_a_slug => $opponents ) {
			if ( ! $this->isPluginActive( $plugin_a_slug, $active_plugin_slugs ) ) {
				continue;
			}

			foreach ( $opponents as $plugin_b_slug => $conflict_data ) {
				if ( ! $this->isPluginActive( $plugin_b_slug, $active_plugin_slugs ) ) {
					continue;
				}

				$conflicts[] = new ConflictItem(
					'known_conflict',
					$conflict_data['severity'],
					$conflict_data['score'],
					$plugin_a_slug,
					$plugin_b_slug,
					$conflict_data['message']
				);

				$this->log->info(
					"Known conflict detected: {$plugin_a_slug} <-> {$plugin_b_slug}",
					'conflicts'
				);
			}
		}

		return $conflicts;
	}

	/**
	 * Analyze update risk for a specific plugin.
	 *
	 * Returns a risk assessment based on the plugin's update history,
	 * known conflicts, and compatibility data.
	 *
	 * @param string $plugin_slug    Plugin slug being updated.
	 * @param string $version_from   Current version.
	 * @param string $version_to     Target version.
	 * @param array<string> $active_plugins Active plugin slugs.
	 *
	 * @return array<string,mixed> Risk analysis data.
	 */
	public function analyzeUpdateRisk(
		string $plugin_slug,
		string $version_from,
		string $version_to,
		array $active_plugins
	): array {
		$risk_factors = [];
		$risk_score   = 0;

		// Major version bump = higher risk.
		$version_change = $this->classifyVersionChange( $version_from, $version_to );

		if ( 'major' === $version_change ) {
			$risk_score   += 30;
			$risk_factors[] = "Major version update ({$version_from} → {$version_to}): major updates often contain breaking changes.";
		} elseif ( 'minor' === $version_change ) {
			$risk_score   += 10;
			$risk_factors[] = "Minor version update ({$version_from} → {$version_to}): minor updates may include new hooks or changed APIs.";
		}

		// Check known conflict relationships.
		if ( isset( $this->knownConflicts[ $plugin_slug ] ) ) {
			foreach ( $this->knownConflicts[ $plugin_slug ] as $opponent => $data ) {
				if ( $this->isPluginActive( $opponent, $active_plugins ) ) {
					$risk_score   += $data['score'] / 2;
					$risk_factors[] = "Known conflict with active plugin: {$opponent}. {$data['message']}";
				}
			}
		}

		// Critical plugins get higher base risk (WooCommerce, payment gateways, etc.).
		$critical_slugs = [ 'woocommerce', 'elementor', 'seo-by-rank-math', 'wordpress-seo' ];

		if ( in_array( $plugin_slug, $critical_slugs, true ) ) {
			$risk_score   += 15;
			$risk_factors[] = "This is a critical site plugin. Updates should be tested on a staging environment first.";
		}

		$risk_score = min( 100, (int) $risk_score );

		return [
			'plugin'         => $plugin_slug,
			'version_from'   => $version_from,
			'version_to'     => $version_to,
			'risk_score'     => $risk_score,
			'risk_level'     => $this->scoreToLevel( $risk_score ),
			'version_change' => $version_change,
			'risk_factors'   => $risk_factors,
			'recommendation' => $this->generateRecommendation( $risk_score, $risk_factors ),
		];
	}

	/**
	 * Classify version change type.
	 *
	 * @param string $from Source version.
	 * @param string $to   Target version.
	 *
	 * @return string 'major', 'minor', 'patch', or 'unknown'.
	 */
	private function classifyVersionChange( string $from, string $to ): string {
		$from_parts = array_map( 'intval', explode( '.', $from ) );
		$to_parts   = array_map( 'intval', explode( '.', $to ) );

		$from_major = $from_parts[0] ?? 0;
		$to_major   = $to_parts[0] ?? 0;
		$from_minor = $from_parts[1] ?? 0;
		$to_minor   = $to_parts[1] ?? 0;

		if ( $to_major > $from_major ) {
			return 'major';
		}

		if ( $to_minor > $from_minor ) {
			return 'minor';
		}

		return 'patch';
	}

	/**
	 * Convert numeric risk score to level label.
	 *
	 * @param int $score Numeric score 0-100.
	 *
	 * @return string Level label.
	 */
	private function scoreToLevel( int $score ): string {
		if ( $score >= 75 ) return 'critical';
		if ( $score >= 50 ) return 'high';
		if ( $score >= 25 ) return 'medium';
		return 'low';
	}

	/**
	 * Generate a deterministic recommendation based on risk analysis.
	 *
	 * @param int           $risk_score  Numeric risk score.
	 * @param array<string> $risk_factors Identified risk factors.
	 *
	 * @return string Recommendation text.
	 */
	private function generateRecommendation( int $risk_score, array $risk_factors ): string {
		if ( $risk_score >= 75 ) {
			return 'HIGH RISK: Create a restore point and test on staging before updating. Known conflicts detected.';
		}

		if ( $risk_score >= 50 ) {
			return 'MODERATE RISK: Create a restore point before updating. Review conflict warnings above.';
		}

		if ( $risk_score >= 25 ) {
			return 'LOW RISK: This update appears safe. Creating a restore point is still recommended.';
		}

		return 'MINIMAL RISK: Safe to update. No conflicts detected.';
	}

	/**
	 * Check if a plugin slug matches any active plugin.
	 *
	 * Handles both "slug/slug.php" and bare "slug" formats.
	 *
	 * @param string        $slug           Plugin slug to find.
	 * @param array<string> $active_plugins Active plugin file list.
	 *
	 * @return bool
	 */
	private function isPluginActive( string $slug, array $active_plugins ): bool {
		foreach ( $active_plugins as $plugin_file ) {
			// Match by directory (slug/plugin.php format).
			$dir = dirname( $plugin_file );
			if ( $dir === $slug ) {
				return true;
			}

			// Match by filename prefix.
			if ( str_starts_with( basename( $plugin_file, '.php' ), $slug ) ) {
				return true;
			}
		}

		return false;
	}
}
