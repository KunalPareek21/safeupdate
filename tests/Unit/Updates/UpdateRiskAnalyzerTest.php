<?php
/**
 * Tests for UpdateRiskAnalyzer.
 *
 * @package SafeUpdateAI\Tests\Unit\Updates
 */

declare(strict_types=1);

namespace SafeUpdateAI\Tests\Unit\Updates;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use SafeUpdateAI\Database\DatabaseManager;
use SafeUpdateAI\Logs\LogManager;
use SafeUpdateAI\Updates\UpdateRiskAnalyzer;

/**
 * @covers \SafeUpdateAI\Updates\UpdateRiskAnalyzer
 */
class UpdateRiskAnalyzerTest extends TestCase {

	private UpdateRiskAnalyzer $analyzer;
	/** @var DatabaseManager&MockObject */
	private DatabaseManager $db;
	/** @var LogManager&MockObject */
	private LogManager $log;

	protected function setUp(): void {
		$this->db  = $this->createMock( DatabaseManager::class );
		$this->log = $this->createMock( LogManager::class );

		// Default: no past failures.
		$this->db->method( 'count' )->willReturn( 0 );
		$this->db->method( 'table' )->willReturn( 'wp_SAFEUPDATE_conflicts' );

		$this->analyzer = new UpdateRiskAnalyzer( $this->db, $this->log );
	}

	public function test_major_version_change_has_higher_risk_than_minor(): void {
		$major = $this->analyzer->analyze( 'some-plugin/some-plugin.php', 'plugin', '1.0.0', '2.0.0' );
		$minor = $this->analyzer->analyze( 'some-plugin/some-plugin.php', 'plugin', '1.3.0', '1.4.0' );

		$this->assertGreaterThan( $minor['risk_score'], $major['risk_score'] );
		$this->assertSame( 'major', $major['version_change'] );
		$this->assertSame( 'minor', $minor['version_change'] );
	}

	public function test_patch_version_change_has_low_risk_score(): void {
		$result = $this->analyzer->analyze( 'simple-plugin/plugin.php', 'plugin', '1.2.3', '1.2.4' );

		$this->assertSame( 'patch', $result['version_change'] );
		$this->assertLessThan( 30, $result['risk_score'] );
	}

	public function test_critical_plugin_has_higher_risk_than_unknown(): void {
		$woo     = $this->analyzer->analyze( 'woocommerce/woocommerce.php', 'plugin', '8.0.0', '8.1.0' );
		$generic = $this->analyzer->analyze( 'unknown-plugin/unknown-plugin.php', 'plugin', '1.0.0', '1.1.0' );

		$this->assertGreaterThan( $generic['risk_score'], $woo['risk_score'] );
	}

	public function test_risk_score_clamped_to_100(): void {
		$result = $this->analyzer->analyze( 'woocommerce/woocommerce.php', 'plugin', '1.0.0', '9.0.0' );

		$this->assertLessThanOrEqual( 100, $result['risk_score'] );
		$this->assertGreaterThanOrEqual( 0, $result['risk_score'] );
	}

	public function test_result_contains_required_keys(): void {
		$result = $this->analyzer->analyze( 'some-plugin/plugin.php', 'plugin', '1.0.0', '1.1.0' );

		foreach ( [ 'slug', 'type', 'version_from', 'version_to', 'version_change', 'risk_score', 'risk_level', 'risk_factors', 'recommendation', 'safe_to_update' ] as $key ) {
			$this->assertArrayHasKey( $key, $result );
		}
	}

	public function test_safe_to_update_false_when_high_risk(): void {
		// Major version change of critical plugin should be unsafe.
		$result = $this->analyzer->analyze( 'woocommerce/woocommerce.php', 'plugin', '7.0.0', '8.0.0' );

		$this->assertFalse( $result['safe_to_update'] );
	}
}
