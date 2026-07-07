<?php
/**
 * Encrypted Options â€” secure storage for sensitive settings like API keys.
 *
 * API keys MUST NEVER appear in:
 * - REST API responses
 * - JavaScript files
 * - Error logs
 * - Browser DevTools
 *
 * @package SafeUpdateAI\Security
 */

declare(strict_types=1);

namespace SafeUpdateAI\Security;

/**
 * Provides encrypted storage for sensitive plugin settings.
 *
 * Uses WordPress AUTH_KEY + SECURE_AUTH_KEY as encryption context.
 * Falls back to base64 obfuscation when OpenSSL is unavailable (shared hosting).
 */
class EncryptedOptions {

	/**
	 * Option key for encrypted settings.
	 *
	 * @var string
	 */
	private const OPTION_KEY = 'SAFEUPDATE_secure_settings';

	/**
	 * Encryption cipher.
	 *
	 * @var string
	 */
	private const CIPHER = 'AES-256-CBC';

	/**
	 * Get a secure setting value.
	 *
	 * @param string $key     The setting key.
	 * @param mixed  $default Default value if not found.
	 *
	 * @return mixed
	 */
	public function get( string $key, mixed $default = null ): mixed {
		$all = $this->getAll();
		return $all[ $key ] ?? $default;
	}

	/**
	 * Set a secure setting value.
	 *
	 * @param string $key   The setting key.
	 * @param mixed  $value The value to store.
	 *
	 * @return bool
	 */
	public function set( string $key, mixed $value ): bool {
		$all         = $this->getAll();
		$all[ $key ] = $value;
		return $this->saveAll( $all );
	}

	/**
	 * Delete a secure setting.
	 *
	 * @param string $key The setting key.
	 *
	 * @return bool
	 */
	public function delete( string $key ): bool {
		$all = $this->getAll();
		unset( $all[ $key ] );
		return $this->saveAll( $all );
	}

	/**
	 * Set multiple settings at once.
	 *
	 * @param array<string, mixed> $values Key-value pairs to store.
	 *
	 * @return bool
	 */
	public function setMany( array $values ): bool {
		$all = array_merge( $this->getAll(), $values );
		return $this->saveAll( $all );
	}

	/**
	 * Get all secure settings (decrypted).
	 *
	 * @return array<string, mixed>
	 */
	public function getAll(): array {
		$raw = get_option( self::OPTION_KEY, '' );

		if ( empty( $raw ) || ! is_string( $raw ) ) {
			return [];
		}

		$decrypted = $this->decrypt( $raw );

		if ( false === $decrypted ) {
			return [];
		}

		$data = json_decode( $decrypted, true );

		return is_array( $data ) ? $data : [];
	}

	/**
	 * Check if encryption is available on this server.
	 *
	 * @return bool
	 */
	public function isEncryptionAvailable(): bool {
		return function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_random_pseudo_bytes' );
	}

	/**
	 * Save all settings (encrypted).
	 *
	 * @param array<string, mixed> $data All settings to store.
	 *
	 * @return bool
	 */
	private function saveAll( array $data ): bool {
		$json      = wp_json_encode( $data );
		$encrypted = $this->encrypt( $json );

		if ( false === $encrypted ) {
			return false;
		}

		return update_option( self::OPTION_KEY, $encrypted, false );
	}

	/**
	 * Encrypt a string value.
	 *
	 * @param string $value The plaintext to encrypt.
	 *
	 * @return string|false Encrypted base64-encoded string or false on failure.
	 */
	private function encrypt( string $value ): string|false {
		if ( ! $this->isEncryptionAvailable() ) {
			// Fallback: base64 obfuscation (not encryption, but prevents casual exposure).
			return base64_encode( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}

		$key = $this->getEncryptionKey();
		$iv  = openssl_random_pseudo_bytes( (int) openssl_cipher_iv_length( self::CIPHER ) );

		$encrypted = openssl_encrypt( $value, self::CIPHER, $key, 0, $iv );

		if ( false === $encrypted ) {
			return false;
		}

		// Store IV alongside encrypted data.
		return base64_encode( $iv . '::' . $encrypted ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt a previously encrypted string.
	 *
	 * @param string $value The encrypted string to decrypt.
	 *
	 * @return string|false Decrypted plaintext or false on failure.
	 */
	private function decrypt( string $value ): string|false {
		$decoded = base64_decode( $value, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		if ( false === $decoded ) {
			return false;
		}

		if ( ! $this->isEncryptionAvailable() ) {
			return $decoded;
		}

		// Check for IV separator.
		if ( ! str_contains( $decoded, '::' ) ) {
			// Legacy base64-only encoding.
			return $decoded;
		}

		[ $iv, $encrypted ] = explode( '::', $decoded, 2 );

		$key = $this->getEncryptionKey();

		return openssl_decrypt( $encrypted, self::CIPHER, $key, 0, $iv );
	}

	/**
	 * Derive encryption key from WordPress secret keys.
	 *
	 * Uses AUTH_KEY and SECURE_AUTH_KEY which are unique per WordPress install.
	 *
	 * @return string 32-byte key for AES-256.
	 */
	private function getEncryptionKey(): string {
		$salt = '';

		if ( defined( 'AUTH_KEY' ) ) {
			$salt .= AUTH_KEY;
		}

		if ( defined( 'SECURE_AUTH_KEY' ) ) {
			$salt .= SECURE_AUTH_KEY;
		}

		// Fallback to site URL + secret if constants not defined.
		if ( empty( $salt ) ) {
			$salt = get_site_url() . wp_salt( 'auth' );
		}

		return substr( hash( 'sha256', $salt ), 0, 32 );
	}
}
