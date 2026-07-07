<?php
/**
 * Tests for MockProvider (used in CI/offline environments).
 *
 * @package SafeUpdateAI\Tests\Unit\AI
 */

declare(strict_types=1);

namespace SafeUpdateAI\Tests\Unit\AI;

use PHPUnit\Framework\TestCase;
use SafeUpdateAI\AI\DTOs\AIRequest;
use SafeUpdateAI\AI\Providers\MockProvider;

/**
 * @covers \SafeUpdateAI\AI\Providers\MockProvider
 */
class MockProviderTest extends TestCase {

	private MockProvider $provider;

	protected function setUp(): void {
		$this->provider = new MockProvider();
	}

	public function test_complete_returns_successful_response(): void {
		$request  = AIRequest::forConflictExplanation( 'hook_conflict: critical severity - Test conflict' );
		$response = $this->provider->complete( $request );

		$this->assertTrue( $response->success );
		$this->assertNotEmpty( $response->content );
	}

	public function test_test_connection_returns_success(): void {
		$result = $this->provider->testConnection();

		$this->assertTrue( $result['success'] );
	}

	public function test_get_provider_id_returns_mock(): void {
		$this->assertSame( 'mock', $this->provider->getProviderId() );
	}

	public function test_is_configured_returns_true(): void {
		$this->assertTrue( $this->provider->isConfigured() );
	}

	public function test_get_available_models_returns_array(): void {
		$models = $this->provider->getAvailableModels();

		$this->assertIsArray( $models );
		$this->assertNotEmpty( $models );
		$this->assertArrayHasKey( 'id', $models[0] );
		$this->assertArrayHasKey( 'name', $models[0] );
	}
}
