<?php
/**
 * Capability Manager â€” manages WordPress capabilities and permission checks.
 *
 * @package SafeUpdateAI\Security
 */

declare(strict_types=1);

namespace SafeUpdateAI\Security;

/**
 * Centralizes capability checks for SafeUpdate AI.
 *
 * Never bypass these checks. All REST API endpoints and admin actions
 * MUST use this class before performing any sensitive operations.
 */
class CapabilityManager {

	/**
	 * Capability required to manage SafeUpdate AI settings.
	 *
	 * @var string
	 */
	public const CAP_MANAGE = 'manage_options';

	/**
	 * Capability required to run updates through SafeUpdate AI.
	 *
	 * @var string
	 */
	public const CAP_UPDATE = 'update_plugins';

	/**
	 * Capability required to view SafeUpdate AI dashboard.
	 *
	 * @var string
	 */
	public const CAP_VIEW = 'install_plugins';

	/**
	 * Capability required to perform rollbacks.
	 *
	 * @var string
	 */
	public const CAP_ROLLBACK = 'manage_options';

	/**
	 * Check if current user can manage SafeUpdate AI settings.
	 *
	 * @return bool
	 */
	public function canManage(): bool {
		return current_user_can( self::CAP_MANAGE );
	}

	/**
	 * Check if current user can run updates.
	 *
	 * @return bool
	 */
	public function canUpdate(): bool {
		return current_user_can( self::CAP_UPDATE );
	}

	/**
	 * Check if current user can view dashboard.
	 *
	 * @return bool
	 */
	public function canView(): bool {
		return current_user_can( self::CAP_VIEW );
	}

	/**
	 * Check if current user can perform rollbacks.
	 *
	 * @return bool
	 */
	public function canRollback(): bool {
		return current_user_can( self::CAP_ROLLBACK );
	}

	/**
	 * Require a capability and die with WP error if not met.
	 *
	 * Use for non-REST contexts (admin pages, etc.).
	 *
	 * @param string $capability The required capability.
	 *
	 * @return void
	 */
	public function requireCapability( string $capability ): void {
		if ( ! current_user_can( $capability ) ) {
			wp_die(
				esc_html__( 'You do not have permission to perform this action.', 'safeupdate' ),
				esc_html__( 'Unauthorized', 'safeupdate' ),
				[ 'response' => 403 ]
			);
		}
	}

	/**
	 * Get \WP_Error if user lacks capability (for REST contexts).
	 *
	 * @param string $capability The required capability.
	 *
	 * @return bool|\WP_Error True if permitted, WP_Error if not.
	 */
	public function checkRestPermission( string $capability ): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error(
				'SAFEUPDATE_unauthorized',
				__( 'You must be logged in to use SafeUpdate AI.', 'safeupdate' ),
				[ 'status' => 401 ]
			);
		}

		if ( ! current_user_can( $capability ) ) {
			return new \WP_Error(
				'SAFEUPDATE_forbidden',
				__( 'You do not have permission to perform this action.', 'safeupdate' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	/**
	 * Validate a nonce for admin actions.
	 *
	 * @param string $nonce  The nonce value to check.
	 * @param string $action The nonce action string.
	 *
	 * @return bool
	 */
	public function validateNonce( string $nonce, string $action ): bool {
		return (bool) wp_verify_nonce( $nonce, $action );
	}
}
