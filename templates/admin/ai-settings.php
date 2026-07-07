<?php
/**
 * AI Settings Page Template
 *
 * Configure optional AI providers: Claude, OpenAI, Gemini, OpenRouter.
 *
 * @package SafeUpdateAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$container       = \SafeUpdateAI\Core\Plugin::getContainer();
$encrypted_opts  = $container->make( \SafeUpdateAI\Security\EncryptedOptions::class );
$ai_service      = $container->make( \SafeUpdateAI\AI\Services\AIService::class );

$settings = (array) get_option( 'SAFEUPDATE_settings', [] );
$secure   = $encrypted_opts->getAll();

$current_provider = $settings['ai_provider'] ?? '';
$current_model    = $settings['ai_model']    ?? '';
$ai_enabled       = ! empty( $settings['ai_enabled'] );
$daily_limit      = (int) ( $settings['ai_daily_limit'] ?? 100 );

$usage_stats = $ai_service->getUsageStats( 7 );

$providers = [
	'claude' => [
		'name'   => 'Claude (Anthropic)',
		'desc'   => 'Opus, Sonnet, Haiku â€” best for nuanced explanations.',
		'models' => [ 'claude-3-5-haiku-latest', 'claude-sonnet-4-5', 'claude-opus-4-5' ],
		'key_hint' => 'sk-ant-...',
	],
	'openai' => [
		'name'   => 'OpenAI',
		'desc'   => 'GPT-4o and GPT-4o-mini â€” fast and reliable.',
		'models' => [ 'gpt-4o-mini', 'gpt-4o', 'gpt-4-turbo' ],
		'key_hint' => 'sk-...',
	],
	'gemini' => [
		'name'   => 'Google Gemini',
		'desc'   => 'Gemini 2.0 Flash â€” efficient and affordable.',
		'models' => [ 'gemini-2.0-flash', 'gemini-1.5-pro', 'gemini-1.5-flash' ],
		'key_hint' => 'AIza...',
	],
	'openrouter' => [
		'name'   => 'OpenRouter',
		'desc'   => '100+ models from one endpoint.',
		'models' => [ 'anthropic/claude-3-haiku', 'openai/gpt-4o-mini', 'google/gemini-flash-1.5' ],
		'key_hint' => 'sk-or-...',
	],
];
?>

<div class="su-page-header">
	<div>
		<h1><?php esc_html_e( 'AI Settings', 'safeupdate' ); ?></h1>
		<p class="su-page-description"><?php esc_html_e( 'Optional. The plugin works fully without AI. Configure a provider to get enhanced plain-English explanations.', 'safeupdate' ); ?></p>
	</div>
</div>

<div class="su-notice su-notice-info su-mb">
	<span class="su-notice-icon">â„¹</span>
	<div>
		<strong><?php esc_html_e( 'AI is optional.', 'safeupdate' ); ?></strong>
		<?php esc_html_e( 'All core features (conflict detection, rollback, health analysis, recovery) work 100% offline. AI adds plain-English summaries and enhanced explanations on top. API keys are encrypted at rest and never exposed to the browser.', 'safeupdate' ); ?>
	</div>
</div>

<div class="su-card su-mb">
	<form data-settings-form="ai/settings" id="safeupdate-settings-form">

		<div class="su-card-header">
			<h2><?php esc_html_e( 'Enable AI Explanations', 'safeupdate' ); ?></h2>
		</div>
		<div class="su-card-body">
			<div class="su-form-row">
				<div class="su-form-label">
					<?php esc_html_e( 'AI Enhancement', 'safeupdate' ); ?>
					<span class="su-label-desc"><?php esc_html_e( 'Requires an API key below', 'safeupdate' ); ?></span>
				</div>
				<div class="su-form-field">
					<div class="su-checkbox-row">
						<input type="checkbox" id="ai_enabled" name="ai_enabled" <?php checked( $ai_enabled ); ?>>
						<label for="ai_enabled"><?php esc_html_e( 'Enable AI-powered explanations', 'safeupdate' ); ?></label>
					</div>
				</div>
			</div>
		</div>

		<div class="su-card-header" style="margin-top:0;">
			<h2><?php esc_html_e( 'Choose AI Provider', 'safeupdate' ); ?></h2>
		</div>
		<div class="su-card-body">
			<div class="su-provider-grid">
				<?php foreach ( $providers as $provider_id => $provider ) : ?>
					<label class="su-provider-card <?php echo $current_provider === $provider_id ? 'is-selected' : ''; ?>">
						<input type="radio" name="ai_provider" value="<?php echo esc_attr( $provider_id ); ?>" <?php checked( $current_provider, $provider_id ); ?>>
						<div class="su-provider-name"><?php echo esc_html( $provider['name'] ); ?></div>
						<div class="su-provider-desc su-text-small"><?php echo esc_html( $provider['desc'] ); ?></div>
					</label>
				<?php endforeach; ?>
			</div>

			<!-- Provider-specific config blocks -->
			<?php foreach ( $providers as $provider_id => $provider ) : ?>
				<div data-provider-config="<?php echo esc_attr( $provider_id ); ?>" <?php echo $current_provider !== $provider_id ? 'hidden' : ''; ?> style="margin-top:16px;">
					<div class="su-form-row">
						<div class="su-form-label">
							<?php esc_html_e( 'API Key', 'safeupdate' ); ?>
							<span class="su-label-desc"><?php echo esc_html( $provider['name'] ); ?></span>
						</div>
						<div class="su-form-field">
							<div class="su-input-password">
								<input type="password" name="api_key_<?php echo esc_attr( $provider_id ); ?>"
									   class="su-input"
									   placeholder="<?php echo esc_attr( $provider['key_hint'] ); ?>"
									   value="<?php echo esc_attr( ! empty( $secure[ $provider_id . '_api_key' ] ) ? 'â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢â€¢' : '' ); ?>"
									   autocomplete="new-password">
								<button type="button" class="su-toggle-password" aria-label="<?php esc_attr_e( 'Show API key', 'safeupdate' ); ?>">ðŸ‘</button>
							</div>
							<span class="su-field-hint">
								<?php esc_html_e( 'Stored encrypted. Leave blank to keep the existing key.', 'safeupdate' ); ?>
							</span>
						</div>
					</div>
					<div class="su-form-row">
						<div class="su-form-label">
							<?php esc_html_e( 'Model', 'safeupdate' ); ?>
						</div>
						<div class="su-form-field">
							<select name="ai_model" class="su-select">
								<?php foreach ( $provider['models'] as $model ) : ?>
									<option value="<?php echo esc_attr( $model ); ?>" <?php selected( $current_model, $model ); ?>>
										<?php echo esc_html( $model ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="su-card-header" style="margin-top:0;">
			<h2><?php esc_html_e( 'Rate Limiting', 'safeupdate' ); ?></h2>
		</div>
		<div class="su-card-body">
			<div class="su-form-row">
				<div class="su-form-label">
					<?php esc_html_e( 'Daily Request Limit', 'safeupdate' ); ?>
					<span class="su-label-desc"><?php esc_html_e( 'Maximum AI requests per day', 'safeupdate' ); ?></span>
				</div>
				<div class="su-form-field">
					<input type="number" name="ai_daily_limit" class="su-input" style="max-width:100px;"
						   value="<?php echo (int) $daily_limit; ?>" min="1" max="10000">
					<span class="su-field-hint"><?php esc_html_e( 'Requests reset at midnight UTC. Prevents unexpected API charges.', 'safeupdate' ); ?></span>
				</div>
			</div>
		</div>

		<div class="su-card-footer">
			<div class="su-form-actions">
				<button type="submit" class="su-btn su-btn-primary"><?php esc_html_e( 'Save AI Settings', 'safeupdate' ); ?></button>
				<button type="button" class="su-btn su-btn-secondary" data-action="test-ai"><?php esc_html_e( 'Test Connection', 'safeupdate' ); ?></button>
				<span class="su-saved-notice">âœ“ <?php esc_html_e( 'Saved', 'safeupdate' ); ?></span>
			</div>
			<div id="su-ai-connection-status" class="su-connection-status" style="display:<?php echo $ai_enabled ? 'flex' : 'none'; ?>; margin-top:8px;"></div>
		</div>
	</form>
</div>

<!-- Usage Stats -->
<?php if ( ! empty( $usage_stats['requests'] ) ) : ?>
<div class="su-card">
	<div class="su-card-header">
		<h2><?php esc_html_e( 'AI Usage (Last 7 Days)', 'safeupdate' ); ?></h2>
	</div>
	<div class="su-card-body">
		<div style="display:grid; grid-template-columns: repeat(4, 1fr); gap:16px 24px;">
			<?php
			$stats = [
				__( 'Total Requests', 'safeupdate' )  => $usage_stats['requests'] ?? 0,
				__( 'Successful', 'safeupdate' )       => $usage_stats['successful'] ?? 0,
				__( 'Failed', 'safeupdate' )           => $usage_stats['failed'] ?? 0,
				__( 'Tokens Used', 'safeupdate' )      => number_format( $usage_stats['total_tokens'] ?? 0 ),
			];
			foreach ( $stats as $label => $val ) : ?>
				<div>
					<div class="su-text-muted su-text-small"><?php echo esc_html( $label ); ?></div>
					<div style="font-size:22px; font-weight:700;"><?php echo esc_html( (string) $val ); ?></div>
				</div>
			<?php endforeach; ?>
		</div>

		<?php
		$today_count = (int) get_transient( 'SAFEUPDATE_daily_count' );
		$percent     = $daily_limit > 0 ? min( 100, (int) ( $today_count / $daily_limit * 100 ) ) : 0;
		?>
		<hr class="su-divider">
		<div class="su-usage-bar-wrap">
			<span class="su-text-small su-font-bold"><?php esc_html_e( 'Daily Limit', 'safeupdate' ); ?></span>
			<div class="su-progress-wrap">
				<div class="su-progress-bar <?php echo $percent >= 90 ? 'su-progress-bar-error' : ( $percent >= 70 ? 'su-progress-bar-warning' : ''); ?>"
					 style="width:<?php echo (int) $percent; ?>%"></div>
			</div>
			<span class="su-usage-label"><?php echo (int) $today_count; ?> / <?php echo (int) $daily_limit; ?> <?php esc_html_e( 'today', 'safeupdate' ); ?></span>
		</div>
	</div>
</div>
<?php endif; ?>
