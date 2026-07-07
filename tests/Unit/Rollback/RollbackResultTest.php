<?php
/**
 * Tests for RollbackResult value object.
 *
 * @package SafeUpdateAI\Tests\Unit\Rollback
 */

declare(strict_types=1);

namespace SafeUpdateAI\Tests\Unit\Rollback;

use PHPUnit\Framework\TestCase;
use SafeUpdateAI\Rollback\RollbackResult;

/**
 * @covers \SafeUpdateAI\Rollback\RollbackResult
 */
class RollbackResultTest extends TestCase {

	public function test_success_factory_sets_correct_status(): void {
		$result = RollbackResult::success( 'All good', [ 'Reverted plugin A' ] );

		$this->assertSame( 'success', $result->getStatus() );
		$this->assertSame( 'All good', $result->getMessage() );
		$this->assertSame( [ 'Reverted plugin A' ], $result->getOperations() );
		$this->assertEmpty( $result->getErrors() );
		$this->assertTrue( $result->isSuccess() );
		$this->assertFalse( $result->isFailure() );
	}

	public function test_failure_factory_sets_correct_status(): void {
		$result = RollbackResult::failure( 'Something broke', [ 'DB error' ] );

		$this->assertSame( 'failure', $result->getStatus() );
		$this->assertSame( 'Something broke', $result->getMessage() );
		$this->assertSame( [ 'DB error' ], $result->getErrors() );
		$this->assertFalse( $result->isSuccess() );
		$this->assertTrue( $result->isFailure() );
	}

	public function test_partial_factory_sets_correct_status(): void {
		$result = RollbackResult::partial( 'Partial restore', [ 'Plugin A' ], [ 'Plugin B failed' ] );

		$this->assertSame( 'partial', $result->getStatus() );
		$this->assertSame( [ 'Plugin A' ], $result->getOperations() );
		$this->assertSame( [ 'Plugin B failed' ], $result->getErrors() );
	}

	public function test_dry_run_factory_sets_correct_status(): void {
		$result = RollbackResult::dryRun( 'Dry run complete', [ 'Would revert: plugin A' ] );

		$this->assertSame( 'dry_run', $result->getStatus() );
		$this->assertSame( [ 'Would revert: plugin A' ], $result->getOperations() );
		$this->assertEmpty( $result->getErrors() );
	}

	public function test_to_array_returns_expected_structure(): void {
		$result = RollbackResult::success( 'OK', [ 'op1' ], [] );
		$arr    = $result->toArray();

		$this->assertArrayHasKey( 'status', $arr );
		$this->assertArrayHasKey( 'message', $arr );
		$this->assertArrayHasKey( 'operations', $arr );
		$this->assertArrayHasKey( 'errors', $arr );
		$this->assertSame( 'success', $arr['status'] );
	}
}
