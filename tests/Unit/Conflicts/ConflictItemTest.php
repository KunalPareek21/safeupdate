<?php
/**
 * Tests for ConflictItem value object.
 *
 * @package SafeUpdateAI\Tests\Unit\Conflicts
 */

declare(strict_types=1);

namespace SafeUpdateAI\Tests\Unit\Conflicts;

use PHPUnit\Framework\TestCase;
use SafeUpdateAI\Conflicts\ConflictItem;

/**
 * @covers \SafeUpdateAI\Conflicts\ConflictItem
 */
class ConflictItemTest extends TestCase {

	public function test_creates_with_all_fields(): void {
		$item = new ConflictItem( 'hook_conflict', 'high', 75, 'plugin-a/plugin-a.php', 'plugin-b/plugin-b.php', 'Plugin A and Plugin B conflict.' );

		$this->assertSame( 'hook_conflict', $item->getType() );
		$this->assertSame( 'high', $item->getSeverity() );
		$this->assertSame( 75, $item->getSeverityScore() );
		$this->assertSame( 'plugin-a/plugin-a.php', $item->getPluginA() );
		$this->assertSame( 'plugin-b/plugin-b.php', $item->getPluginB() );
	}

	public function test_to_array_returns_expected_structure(): void {
		$item = new ConflictItem( 'asset_conflict', 'medium', 50, null, null, 'Duplicate jQuery version.' );

		$arr = $item->toArray();

		$this->assertArrayHasKey( 'conflict_type', $arr );
		$this->assertArrayHasKey( 'severity', $arr );
		$this->assertArrayHasKey( 'description', $arr );
		$this->assertArrayHasKey( 'plugin_a', $arr );
		$this->assertArrayHasKey( 'plugin_b', $arr );
		$this->assertSame( 'asset_conflict', $arr['conflict_type'] );
	}

	public function test_severity_score_is_stored_correctly(): void {
		$critical = new ConflictItem( 'type', 'critical', 100, null, null, 'desc' );
		$high     = new ConflictItem( 'type', 'high',     75,  null, null, 'desc' );
		$medium   = new ConflictItem( 'type', 'medium',   50,  null, null, 'desc' );
		$low      = new ConflictItem( 'type', 'low',      25,  null, null, 'desc' );

		$this->assertSame( 100, $critical->getSeverityScore() );
		$this->assertSame( 75,  $high->getSeverityScore() );
		$this->assertSame( 50,  $medium->getSeverityScore() );
		$this->assertSame( 25,  $low->getSeverityScore() );
	}

	public function test_plugin_a_null_by_default(): void {
		$item = new ConflictItem( 'type', 'low', 25, null, null, 'desc' );
		$arr  = $item->toArray();

		$this->assertNull( $arr['plugin_a'] );
		$this->assertNull( $arr['plugin_b'] );
	}
}
