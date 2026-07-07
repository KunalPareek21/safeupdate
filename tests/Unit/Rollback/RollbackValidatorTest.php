<?php
/**
 * Tests for RollbackValidator.
 *
 * @package SafeUpdateAI\Tests\Unit\Rollback
 */

declare(strict_types=1);

namespace SafeUpdateAI\Tests\Unit\Rollback;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use SafeUpdateAI\Logs\LogManager;
use SafeUpdateAI\Rollback\RollbackValidator;

/**
 * @covers \SafeUpdateAI\Rollback\RollbackValidator
 */
class RollbackValidatorTest extends TestCase {

	private RollbackValidator $validator;
	/** @var LogManager&MockObject */
	private LogManager $log;

	protected function setUp(): void {
		$this->log       = $this->createMock( LogManager::class );
		$this->validator = new RollbackValidator( $this->log );
	}

	private function validSnapshot(): array {
		return [
			'version'        => '1',
			'captured_at'    => '2024-01-01T00:00:00+00:00',
			'wp_version'     => '6.4.2',
			'php_version'    => '8.2.0',
			'active_plugins' => [ 'woocommerce/woocommerce.php' ],
			'plugin_states'  => [],
			'theme_state'    => [ 'stylesheet' => 'twentytwentyfour', 'version' => '1.0' ],
		];
	}

	public function test_valid_snapshot_passes(): void {
		$result = $this->validator->validate( $this->validSnapshot() );
		$this->assertTrue( $result->isValid() );
	}

	public function test_empty_snapshot_fails(): void {
		$result = $this->validator->validate( [] );
		$this->assertFalse( $result->isValid() );
	}

	public function test_missing_version_field_fails(): void {
		$snapshot = $this->validSnapshot();
		unset( $snapshot['version'] );

		$result = $this->validator->validate( $snapshot );
		$this->assertFalse( $result->isValid() );
	}

	public function test_missing_required_field_fails(): void {
		$snapshot = $this->validSnapshot();
		unset( $snapshot['wp_version'] );

		$result = $this->validator->validate( $snapshot );
		$this->assertFalse( $result->isValid() );
	}

	public function test_active_plugins_must_be_array(): void {
		$snapshot                    = $this->validSnapshot();
		$snapshot['active_plugins']  = 'not-an-array';

		$result = $this->validator->validate( $snapshot );
		$this->assertFalse( $result->isValid() );
	}

	public function test_plugin_states_must_be_array(): void {
		$snapshot                   = $this->validSnapshot();
		$snapshot['plugin_states']  = 'invalid';

		$result = $this->validator->validate( $snapshot );
		$this->assertFalse( $result->isValid() );
	}
}
