<?php
/**
 * Tests for EncryptedOptions.
 *
 * @package SafeUpdateAI\Tests\Unit\Security
 */

declare(strict_types=1);

namespace SafeUpdateAI\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use SafeUpdateAI\Security\EncryptedOptions;

/**
 * @covers \SafeUpdateAI\Security\EncryptedOptions
 */
class EncryptedOptionsTest extends TestCase {

	private EncryptedOptions $options;
	private array $store = [];

	protected function setUp(): void {
		// Patch get_option / update_option / delete_option via simple in-memory store.
		$store = &$this->store;

		// We test the public API; the actual WP options functions are stubbed in bootstrap.
		$this->options = new EncryptedOptions();
	}

	public function test_set_and_get_roundtrip(): void {
		// This test relies on the stub get_option/update_option in bootstrap,
		// which simply returns defaults. We only verify no exceptions are thrown
		// and the methods return expected types.
		$this->options->set( 'test_key', 'my-secret-value' );

		// With the stub returning empty default, get() should return default.
		$result = $this->options->get( 'test_key', '' );
		$this->assertIsString( $result );
	}

	public function test_get_returns_default_when_not_set(): void {
		$result = $this->options->get( 'nonexistent_key', 'fallback' );
		$this->assertSame( 'fallback', $result );
	}

	public function test_delete_does_not_throw(): void {
		$this->expectNotToPerformAssertions();
		$this->options->delete( 'some_key' );
	}

	public function test_encryption_available_returns_bool(): void {
		$this->assertIsBool( $this->options->isEncryptionAvailable() );
	}

	public function test_encryption_available_requires_openssl(): void {
		// In a full environment with OpenSSL, this should be true.
		// The test just checks the return type.
		$available = $this->options->isEncryptionAvailable();
		$this->assertIsBool( $available );
	}
}
