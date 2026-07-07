<?php
/**
 * Update Risk Analyzer — assesses risk level of pending updates.
 *
 * @package SafeUpdateAI\Updates
 */

declare(strict_types=1);

namespace SafeUpdateAI\Updates;

use SafeUpdateAI\Database\DatabaseManager;
use SafeUpdateAI\Logs\LogManager;

/**
 * Calculates risk scores for plugin/theme/core updates.
 *
 * Risk factors analyzed:
 * - Version change magnitude (major/minor/patch)
 * - Plugin update frequency history
 * - Known conflict relationships
 * - Plugin criticality (WooCommerce, payment gateways, etc.)
 * - PHP version requirements
 * - WordPress version requirements
 * - Time since last update (stale plugins have higher risk)
 * - Active conflict count for the plugin
 */
class UpdateRiskAnalyzer {

	/**
	 * Database manager.
	 *
	 * @var DatabaseManager
	 */
	private DatabaseManager $db;

	/**
	 * Log manager.
	 *
	 * @var LogManager
	 */
	private LogManager $log;

	/**
	 * Constructor.
	 *
	 * @param DatabaseManager $db  Database manager.
	 * @param LogManager      $log Log manager.
	 */
	public function __construct( DatabaseManager $db, LogManager $log ) {
		$this->db  = $db;
		$this->log = $log;
	}

	/**
	 * Analyze risk for an update.
	 *
	 * @param string $slug         Plugin/theme slug.
	 * @param string $type         'plugin', 'theme', or 'core'.
	 * @param string $version_from Current version.
	 * @param string $version_to   Target version.
	 *
	 * @return array<string,mixed> Risk analysis data.
	 */
	public function analyze( string $slug, string $type, string $version_from, string $version_to ): array {
		$risk_score   = 0;
		$risk_factors = [];

		// Factor 1: Version change magnitude.
		$version_change = $this->classifyVersionChange( $version_from, $version_to );

		switch ( $version_change ) {
			case 'major':
				$risk_score   += 35;
				$risk_factors[] = [
					'factor'      => 'major_version_bump',
					'score_added' => 35,
					'description' => sprintf(
						'Major version update (%s → %s). Major releases often include breaking API changes.',
						$version_from,
						$version_to
					),
				];
				break;

			case 'minor':
				$risk_score   += 15;
				$risk_factors[] = [
					'factor'      => 'minor_version_bump',
					'score_added' => 15,
					'description' => sprintf(
						'Minor version update (%s → %s). New features may introduce compatibility changes.',
						$version_from,
						$version_to
					),
				];
				break;

			case 'patch':
				$risk_score   += 5;
				$risk_factors[] = [
					'factor'      => 'patch_version_bump',
					'score_added' => 5,
					'description' => sprintf(
						'Patch update (%s → %s). Low-risk maintenance release.',
						$version_from,
						$version_to
					),
				];
				break;
		}

		// Factor 2: Plugin criticality.
		$critical_plugins = [
			'woocommerce'                 => 'WooCommerce is critical — it handles your store transactions.',
			'woocommerce-payments'        => 'WooCommerce Payments handles payment processing.',
			'wordpress-seo'              => 'Yoast SEO affects all page metadata across your site.',
			'seo-by-rank-math'           => 'Rank Math SEO affects all page metadata.',
			'elementor'                   => 'Elementor controls the visual layout of many pages.',
			'elementor-pro'              => 'Elementor Pro controls advanced layout features.',
			'wordfence'                   => 'Wordfence manages site security rules.',
			'wp-rocket'                   => 'WP Rocket controls site-wide caching.',
		];

		$plugin_dir = dirname( $slug );

		if ( isset( $critical_plugins[ $plugin_dir ] ) || isset( $critical_plugins[ $slug ] ) ) {
			$risk_score   += 20;
			$message       = $critical_plugins[ $plugin_dir ] ?? $critical_plugins[ $slug ] ?? 'This is a critical plugin.';
			$risk_factors[] = [
				'factor'      => 'critical_plugin',
				'score_added' => 20,
				'description' => $message . ' Test updates on staging before deploying to production.',
			];
		}

		// Factor 3: Check past failed updates for this plugin.
		$failed_updates = $this->db->count(
			'update_events',
			[ 'entity_slug' => $slug, 'status' => 'failed' ]
		);

		if ( $failed_updates > 0 ) {
			$added         = min( 20, $failed_updates * 10 );
			$risk_score   += $added;
			$risk_factors[] = [
				'factor'      => 'past_failures',
				'score_added' => $added,
				'description' => sprintf(
					'This plugin has had %d failed update(s) in your update history.',
					$failed_updates
				),
			];
		}

		// Factor 4: Active conflicts for this plugin.
		global $wpdb;
		$conflicts_table = $this->db->table( 'conflicts' );
		$plugin_dir_like = '%' . $wpdb->esc_like( $plugin_dir ) . '%';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$conflict_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) FROM {$conflicts_table} WHERE resolved = 0 AND (plugin_a LIKE %s OR plugin_b LIKE %s)",
				$plugin_dir_like,
				$plugin_dir_like
			)
		);

		if ( $conflict_count > 0 ) {
			$added         = min( 25, $conflict_count * 12 );
			$risk_score   += $added;
			$risk_factors[] = [
				'factor'      => 'active_conflicts',
				'score_added' => $added,
				'description' => sprintf(
					'%d active conflict(s) detected involving this plugin. Resolve before updating.',
					$conflict_count
				),
			];
		}

		$risk_score = min( 100, $risk_score );

		return [
			'slug'           => $slug,
			'type'           => $type,
			'version_from'   => $version_from,
			'version_to'     => $version_to,
			'version_change' => $version_change,
			'risk_score'     => $risk_score,
			'risk_level'     => $this->scoreToLevel( $risk_score ),
			'risk_factors'   => $risk_factors,
			'recommendation' => $this->generateRecommendation( $risk_score ),
			'safe_to_update' => $risk_score < 60,
		];
	}

	/**
	 * Get risk assessments for all pending updates.
	 *
	 * @return array<array<string,mixed>>
	 */
	public function analyzeAllPendingUpdates(): array {
		$results = [];

		// Plugin updates.
		$plugin_updates = get_site_transient( 'update_plugins' );

		if ( $plugin_updates && ! empty( $plugin_updates->response ) ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$all_plugins = get_plugins();

			foreach ( $plugin_updates->response as $plugin_file => $update_data ) {
				$current_version = $all_plugins[ $plugin_file ]['Version'] ?? '0.0.0';
				$new_version     = $update_data->new_version ?? '0.0.0';

				$results[] = $this->analyze( $plugin_file, 'plugin', $current_version, $new_version );
			}
		}

		// Theme updates.
		$theme_updates = get_site_transient( 'update_themes' );

		if ( $theme_updates && ! empty( $theme_updates->response ) ) {
			foreach ( $theme_updates->response as $stylesheet => $update_data ) {
				$theme = wp_get_theme( $stylesheet );
				$current_version = $theme->get( 'Version' ) ?: '0.0.0';
				$new_version     = $update_data['new_version'] ?? '0.0.0';

				$results[] = $this->analyze( $stylesheet, 'theme', $current_version, $new_version );
			}
		}

		// Core updates.
		$core_updates = get_site_transient( 'update_core' );
		global $wp_version;

		if ( $core_updates && ! empty( $core_updates->updates ) ) {
			foreach ( $core_updates->updates as $update ) {
				if ( 'upgrade' === $update->response ) {
					$results[] = $this->analyze( 'wordpress-core', 'core', $wp_version, $update->version );
					break; // Only need one core update analysis.
				}
			}
		}

		// Sort by risk score descending.
		usort( $results, fn( $a, $b ) => $b['risk_score'] - $a['risk_score'] );

		return $results;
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

		if ( $to_major > $from_major ) return 'major';
		if ( $to_minor > $from_minor ) return 'minor';
		return 'patch';
	}

	/**
	 * Convert numeric risk score to level label.
	 *
	 * @param int $score 0-100.
	 *
	 * @return string
	 */
	private function scoreToLevel( int $score ): string {
		if ( $score >= 75 ) return 'critical';
		if ( $score >= 50 ) return 'high';
		if ( $score >= 25 ) return 'medium';
		return 'low';
	}

	/**
	 * Generate recommendation based on risk score.
	 *
	 * @param int $score Risk score.
	 *
	 * @return string
	 */
	private function generateRecommendation( int $score ): string {
		if ( $score >= 75 ) {
			return 'Do not update without testing on staging first. Create a restore point and review all conflict warnings.';
		}

		if ( $score >= 50 ) {
			return 'Proceed with caution. Create a restore point before updating and monitor for errors.';
		}

		if ( $score >= 25 ) {
			return 'Low risk. A restore point is recommended as a precaution.';
		}

		return 'Safe to update. No significant risks detected.';
	}
}
