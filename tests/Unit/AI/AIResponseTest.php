<?php
/**
 * Tests for AIResponse DTO.
 *
 * @package SafeUpdateAI\Tests\Unit\AI
 */

declare(strict_types=1);

namespace SafeUpdateAI\Tests\Unit\AI;

use PHPUnit\Framework\TestCase;
use SafeUpdateAI\AI\DTOs\AIResponse;

/**
 * @covers \SafeUpdateAI\AI\DTOs\AIResponse
 */
class AIResponseTest extends TestCase {

	public function test_success_factory(): void {
		$response = AIResponse::success( 'Hello world', 'gpt-4o', 150, 50 );

		$this->assertTrue( $response->success );
		$this->assertSame( 'Hello world', $response->content );
		$this->assertSame( 'gpt-4o', $response->model );
		$this->assertSame( 150, $response->inputTokens );
		$this->assertSame( 50, $response->outputTokens );
		$this->assertSame( 200, $response->getTotalTokens() );
		$this->assertEmpty( $response->errorMessage );
	}

	public function test_failure_factory(): void {
		$response = AIResponse::failure( 'Rate limit exceeded', 50 );

		$this->assertFalse( $response->success );
		$this->assertEmpty( $response->content );
		$this->assertSame( 'Rate limit exceeded', $response->errorMessage );
		$this->assertSame( 50, $response->latencyMs );
	}

	public function test_total_tokens_sums_correctly(): void {
		$response = AIResponse::success( 'content', 'claude-3-5', 300, 200 );

		$this->assertSame( 500, $response->getTotalTokens() );
	}

	public function test_zero_tokens_for_failure(): void {
		$response = AIResponse::failure( 'error' );

		$this->assertSame( 0, $response->getTotalTokens() );
	}
}
