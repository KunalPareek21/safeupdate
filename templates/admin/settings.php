<?php
/**
 * General Settings Page Template
 *
 * Plugin configuration: restore points, notifications, logging.
 *
 * @package SafeUpdateAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings = (array) get_option( 'SAFEUPDATE_settings', [] );
$defaults = [
	'auto_create_restore_points' => true,
	'auto_rollback_on_failure'   => false,
	'max_restore_points'         => 10,
	'conflict_scan_on_update'    => true,
	'email_notifications'        => false,
	'notification_email'         => get_option( 'admin_email' ),
	'log_retention_days'         => 30,
];
$s = array_merge( $defaults, $settings );
?>

<div class="su-page-header">
	<div>
		<h1><?php esc_html_e( 'Settings', 'safeupdate' ); ?></h1>
		<p class="su-page-description"><?php esc_html_e( 'Configure SafeUpdate AI behavior, restore points, and notifications.', 'safeupdate' ); ?></p>
	</div>
</div>

<div class="su-card">
	<form data-settings-form="settings" id="safeupdate-settings-form">
		<?php wp_nonce_field( 'wp_rest' ); ?>

		<div class="su-card-header">
			<h2><?php esc_html_e( 'Update Safety', 'safeupdate' ); ?></h2>
		</div>
		<div class="su-card-body">

			<div class="su-form-row">
				<div class="su-form-label">
					<?php esc_html_e( 'Auto Restore Points', 'safeupdate' ); ?>
					<span class="su-label-desc"><?php esc_html_e( 'Create restore points automatically before updates', 'safeupdate' ); ?></span>
				</div>
				<div class="su-form-field">
					<div class="su-checkbox-row">
						<input type="checkbox" id="auto_create_restore_points" name="auto_create_restore_points" <?php checked( $s['auto_create_restore_points'] ); ?>>
						<label for="auto_create_restore_points"><?php esc_html_e( 'Enable automatic restore point creation', 'safeupdate' ); ?></label>
					</div>
				</div>
			</div>

			<div class="su-form-row">
				<div class="su-form-label">
					<?php esc_html_e( 'Auto Rollback', 'safeupdate' ); ?>
					<span class="su-label-desc"><?php esc_html_e( 'Automatically rollback if a safe update fails', 'safeupdate' ); ?></span>
				</div>
				<div class="su-form-field">
					<div class="su-checkbox-row">
						<input type="checkbox" id="auto_rollback_on_failure" name="auto_rollback_on_failure" <?php checked( $s['auto_rollback_on_failure'] ); ?>>
						<label for="auto_rollback_on_failure"><?php esc_html_e( 'Automatically rollback failed updates', 'safeupdate' ); ?></label>
					</div>
					<span class="su-field-hint"><?php esc_html_e( 'Recommended for production sites. Rolls back plugin state if the update returns an error.', 'safeupdate' ); ?></span>
				</div>
			</div>

			<div class="su-form-row">
				<div class="su-form-label">
					<?php esc_html_e( 'Max Restore Points', 'safeupdate' ); ?>
					<span class="su-label-desc"><?php esc_html_e( 'Oldest points are pruned automatically', 'safeupdate' ); ?></span>
				</div>
				<div class="su-form-field">
					<input type="number" name="max_restore_points" id="max_restore_points" class="su-input" style="max-width:100px;"
						   value="<?php echo (int) $s['max_restore_points']; ?>" min="1" max="50">
					<span class="su-field-hint"><?php esc_html_e( 'Between 1 and 50. Older restore points are deleted when the limit is reached.', 'safeupdate' ); ?></span>
				</div>
			</div>

			<div class="su-form-row">
				<div class="su-form-label">
					<?php esc_html_e( 'Scan Before Updates', 'safeupdate' ); ?>
					<span class="su-label-desc"><?php esc_html_e( 'Run conflict scan before each update', 'safeupdate' ); ?></span>
				</div>
				<div class="su-form-field">
					<div class="su-checkbox-row">
						<input type="checkbox" id="conflict_scan_on_update" name="conflict_scan_on_update" <?php checked( $s['conflict_scan_on_update'] ); ?>>
						<label for="conflict_scan_on_update"><?php esc_html_e( 'Check for conflicts before updating', 'safeupdate' ); ?></label>
					</div>
				</div>
			</div>
		</div>

		<div class="su-card-header" style="margin-top:0;">
			<h2><?php esc_html_e( 'Email Notifications', 'safeupdate' ); ?></h2>
		</div>
		<div class="su-card-body">

			<div class="su-form-row">
				<div class="su-form-label">
					<?php esc_html_e( 'Email Alerts', 'safeupdate' ); ?>
					<span class="su-label-desc"><?php esc_html_e( 'Send email alerts on failures and recovery events', 'safeupdate' ); ?></span>
				</div>
				<div class="su-form-field">
					<div class="su-checkbox-row">
						<input type="checkbox" id="email_notifications" name="email_notifications" <?php checked( $s['email_notifications'] ); ?>>
						<label for="email_notifications"><?php esc_html_e( 'Enable email notifications', 'safeupdate' ); ?></label>
					</div>
				</div>
			</div>

			<div class="su-form-row">
				<div class="su-form-label">
					<?php esc_html_e( 'Notification Email', 'safeupdate' ); ?>
					<span class="su-label-desc"><?php esc_html_e( 'Recipient for alert emails', 'safeupdate' ); ?></span>
				</div>
				<div class="su-form-field">
					<input type="email" name="notification_email" id="notification_email" class="su-input"
						   value="<?php echo esc_attr( $s['notification_email'] ); ?>">
					<span class="su-field-hint"><?php esc_html_e( 'Leave blank to use the admin email address.', 'safeupdate' ); ?></span>
				</div>
			</div>
		</div>

		<div class="su-card-header" style="margin-top:0;">
			<h2><?php esc_html_e( 'Logging', 'safeupdate' ); ?></h2>
		</div>
		<div class="su-card-body">

			<div class="su-form-row">
				<div class="su-form-label">
					<?php esc_html_e( 'Log Retention', 'safeupdate' ); ?>
					<span class="su-label-desc"><?php esc_html_e( 'Days to keep activity logs', 'safeupdate' ); ?></span>
				</div>
				<div class="su-form-field">
					<input type="number" name="log_retention_days" id="log_retention_days" class="su-input" style="max-width:100px;"
						   value="<?php echo (int) $s['log_retention_days']; ?>" min="1" max="365">
					<span class="su-field-hint"><?php esc_html_e( 'Between 1 and 365 days. Older log entries are deleted during weekly cleanup.', 'safeupdate' ); ?></span>
				</div>
			</div>
		</div>

		<div class="su-card-footer">
			<div class="su-form-actions">
				<button type="submit" class="su-btn su-btn-primary"><?php esc_html_e( 'Save Settings', 'safeupdate' ); ?></button>
				<span class="su-saved-notice">âœ“ <?php esc_html_e( 'Saved', 'safeupdate' ); ?></span>
			</div>
		</div>
	</form>
</div>
