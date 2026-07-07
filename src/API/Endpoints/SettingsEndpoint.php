<?php
/**
 * Settings Endpoint â€” general plugin settings.
 *
 * @package SafeUpdateAI\API\Endpoints
 */

declare(strict_types=1);

namespace SafeUpdateAI\API\Endpoints;

use WP_REST_Request;
use WP_REST_Response;

/**
 * REST endpoint for plugin settings management.
 */
class SettingsEndpoint extends AbstractEndpoint {

	/**
	 * Register routes.
	 *
	 * @param string $namespace REST namespace.
	 *
	 * @return void
	 */
	public function register( string $namespace ): void {
		register_rest_route(
			$namespace,
			'/settings',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'handleGet' ],
					'permission_callback' => [ $this, 'requireAdmin' ],
				],
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'handleUpdate' ],
					'permission_callback' => [ $this, 'requireAdmin' ],
				],
			]
		);
	}

	/**
	 * GET /settings.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleGet( WP_REST_Request $request ): WP_REST_Response {
		$settings = get_option( 'SAFEUPDATE_settings', [] );

		// Strip AI-related keys â€” those are served from /ai/settings.
		$public = array_filter(
			$settings,
			fn( string $key ) => ! str_starts_with( $key, 'ai_' ),
			ARRAY_FILTER_USE_KEY
		);

		// Merge with defaults so the frontend always gets a complete object.
		$defaults = [
			'safe_updates_enabled'       => true,
			'auto_restore_point'         => true,
			'auto_rollback'              => false,
			'risk_threshold'             => 70,
			'max_restore_points'         => 10,
			'conflict_scanning_enabled'  => true,
			'block_on_critical_conflict' => true,
			'scan_schedule'              => 'daily',
			'email_alerts'               => false,
			'alert_email'                => '',
			'admin_notices'              => true,
			'log_retention_days'         => 30,
			'delete_data_on_uninstall'   => false,
		];

		return $this->success( array_merge( $defaults, $public ) );
	}

	/**
	 * POST /settings.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_REST_Response
	 */
	public function handleUpdate( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->get_json_params();

		if ( ! is_array( $body ) ) {
			return $this->error( 'Invalid request body.', 400 );
		}

		$settings = get_option( 'SAFEUPDATE_settings', [] );

		$allowed = [
			// Updates.
			'safe_updates_enabled'       => 'bool',
			'auto_restore_point'         => 'bool',
			'auto_rollback'              => 'bool',
			'risk_threshold'             => 'int',
			'max_restore_points'         => 'int',
			// Conflicts.
			'conflict_scanning_enabled'  => 'bool',
			'block_on_critical_conflict' => 'bool',
			'scan_schedule'              => 'string',
			// Notifications.
			'email_alerts'               => 'bool',
			'alert_email'                => 'email',
			'admin_notices'              => 'bool',
			// Data.
			'log_retention_days'         => 'int',
			'delete_data_on_uninstall'   => 'bool',
		];

		$allowed_schedules = [ 'hourly', 'twicedaily', 'daily', 'weekly' ];

		foreach ( $allowed as $key => $type ) {
			if ( ! array_key_exists( $key, $body ) ) {
				continue;
			}

			switch ( $type ) {
				case 'bool':
					$settings[ $key ] = (bool) $body[ $key ];
					break;
				case 'int':
					$settings[ $key ] = (int) $body[ $key ];
					break;
				case 'email':
					$email = sanitize_email( (string) $body[ $key ] );
					if ( is_email( $email ) || '' === $email ) {
						$settings[ $key ] = $email;
					}
					break;
				case 'string':
					$value = sanitize_text_field( (string) $body[ $key ] );
					// For scan_schedule, validate against allowed values.
					if ( 'scan_schedule' === $key ) {
						if ( in_array( $value, $allowed_schedules, true ) ) {
							$settings[ $key ] = $value;
						}
					} else {
						$settings[ $key ] = $value;
					}
					break;
			}
		}

		update_option( 'SAFEUPDATE_settings', $settings );

		return $this->success( [ 'message' => 'Settings saved.' ] );
	}
}
