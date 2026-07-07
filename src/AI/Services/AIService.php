<?php
/**
 * AI Service â€” high-level service for AI operations with retry, caching, and rate limiting.
 *
 * @package SafeUpdateAI\AI\Services
 */

declare(strict_types=1);

namespace SafeUpdateAI\AI\Services;

use SafeUpdateAI\AI\DTOs\AIRequest;
use SafeUpdateAI\AI\DTOs\AIResponse;
use SafeUpdateAI\Logs\LogManager;
use SafeUpdateAI\Security\EncryptedOptions;

/**
 * Wraps AI provider calls with retry logic, caching, rate limiting, and usage tracking.
 *
 * Features:
 * - Automatic retry on transient failures (network errors, rate limits)
 * - Simple response caching via WordPress transients
 * - Daily usage limit enforcement
 * - Token usage tracking to database
 * - Graceful fallback to native engine on failure
 */
class AIService {

	/**
	 * Provider factory.
	 *
	 * @var AIProviderFactory
	 */
	private AIProviderFactory $factory;

	/**
	 * Encrypted options.
	 *
	 * @var EncryptedOptions
	 */
	private EncryptedOptions $options;

	/**
	 * Log manager.
	 *
	 * @var LogManager
	 */
	private LogManager $log;

	/**
	 * Maximum retries on transient failure.
	 *
	 * @var int
	 */
	private int $maxRetries = 2;

	/**
	 * Constructor.
	 *
	 * @param AIProviderFactory $factory AI provider factory.
	 * @param EncryptedOptions  $options Encrypted options.
	 * @param LogManager        $log     Log manager.
	 */
	public function __construct( AIProviderFactory $factory, EncryptedOptions $options, LogManager $log ) {
		$this->factory = $factory;
		$this->options = $options;
		$this->log     = $log;
	}

	/**
	 * Send a request to the configured AI provider.
	 *
	 * @param AIRequest $request The AI request.
	 *
	 * @return AIResponse
	 */
	public function complete( AIRequest $request ): AIResponse {
		// Check if AI is enabled.
		$settings = get_option( 'SAFEUPDATE_settings', [] );

		if ( empty( $settings['ai_enabled'] ) || empty( $settings['ai_provider'] ) ) {
			return AIResponse::failure( 'AI is not configured. Enable it in SafeUpdate AI Settings.' );
		}

		// Check daily rate limit.
		if ( $this->isDailyLimitExceeded() ) {
			$limit = (int) ( $settings['ai_daily_limit'] ?? 100 );
			return AIResponse::failure( "Daily AI request limit of {$limit} reached. Resets at midnight." );
		}

		// Check response cache.
		$cache_key = 'SAFEUPDATE_' . md5( $request->requestType . $request->prompt );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached && is_array( $cached ) ) {
			$this->log->debug( 'AI response served from cache.', 'ai' );
			return AIResponse::success(
				content: $cached['content'],
				model: $cached['model'] . ' (cached)',
				inputTokens: 0,
				outputTokens: 0,
				latencyMs: 0
			);
		}

		// Attempt with retries.
		$provider  = $this->factory->create();
		$response  = null;
		$last_error = '';

		for ( $attempt = 1; $attempt <= $this->maxRetries + 1; $attempt++ ) {
			$response = $provider->complete( $request );

			if ( $response->success ) {
				break;
			}

			$last_error = $response->errorMessage;
			$this->log->warning( "AI attempt {$attempt} failed: {$last_error}", 'ai' );

			// Exponential backoff between retries.
			if ( $attempt <= $this->maxRetries ) {
				sleep( $attempt );
			}
		}

		if ( ! $response || ! $response->success ) {
			$this->log->error( "AI request failed after {$this->maxRetries} retries: {$last_error}", 'ai' );
			return AIResponse::failure( "AI request failed: {$last_error}" );
		}

		// Cache successful responses for non-time-sensitive types.
		$cacheable_types = [ 'conflict_explanation', 'health_summary' ];

		if ( in_array( $request->requestType, $cacheable_types, true ) ) {
			set_transient( $cache_key, [ 'content' => $response->content, 'model' => $response->model ], HOUR_IN_SECONDS );
		}

		// Track usage.
		$this->trackUsage( $response, $settings['ai_provider'] ?? '', $request->requestType );
		$this->incrementDailyCount();

		return $response;
	}

	/**
	 * Test the AI provider connection.
	 *
	 * @param string $provider_id Provider ID to test.
	 *
	 * @return array{success: bool, message: string, latency_ms: int}
	 */
	public function testConnection( string $provider_id ): array {
		$settings = get_option( 'SAFEUPDATE_settings', [] );
		$timeout  = (int) ( $settings['ai_timeout'] ?? 30 );
		$provider = $this->factory->createProvider( $provider_id, '', $timeout );

		return $provider->testConnection();
	}

	/**
	 * Check if today's daily limit has been exceeded.
	 *
	 * @return bool
	 */
	private function isDailyLimitExceeded(): bool {
		$settings = get_option( 'SAFEUPDATE_settings', [] );
		$limit    = (int) ( $settings['ai_daily_limit'] ?? 100 );

		if ( $limit <= 0 ) {
			return false;
		}

		$today_count = (int) get_transient( 'SAFEUPDATE_daily_count' );
		return $today_count >= $limit;
	}

	/**
	 * Increment today's usage counter.
	 *
	 * @return void
	 */
	private function incrementDailyCount(): void {
		$key   = 'SAFEUPDATE_daily_count';
		$count = (int) get_transient( $key );

		// Set with expiry at midnight.
		$seconds_until_midnight = strtotime( 'tomorrow midnight' ) - time();
		set_transient( $key, $count + 1, $seconds_until_midnight );
	}

	/**
	 * Track AI usage in the database.
	 *
	 * @param AIResponse $response     AI response.
	 * @param string     $provider     Provider ID.
	 * @param string     $request_type Request type.
	 *
	 * @return void
	 */
	private function trackUsage( AIResponse $response, string $provider, string $request_type ): void {
		global $wpdb;

		$table = $wpdb->prefix . 'SAFEUPDATE_usage';

		$wpdb->insert(
			$table,
			[
				'provider'      => $provider,
				'model'         => $response->model,
				'tokens_input'  => $response->inputTokens,
				'tokens_output' => $response->outputTokens,
				'request_type'  => $request_type,
				'status'        => $response->success ? 'success' : 'failure',
				'latency_ms'    => $response->latencyMs,
				'created_at'    => current_time( 'mysql' ),
			]
		);
	}

	/**
	 * Get AI usage statistics.
	 *
	 * @param int $days Days to look back.
	 *
	 * @return array<string,mixed>
	 */
	public function getUsageStats( int $days = 30 ): array {
		global $wpdb;

		$table     = $wpdb->prefix . 'SAFEUPDATE_usage';
		$threshold = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		$stats = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) as total_requests, SUM(tokens_input + tokens_output) as total_tokens, AVG(latency_ms) as avg_latency FROM {$table} WHERE created_at >= %s AND status = 'success'",
				$threshold
			),
			ARRAY_A
		);

		$today_count = (int) get_transient( 'SAFEUPDATE_daily_count' );
		$settings    = get_option( 'SAFEUPDATE_settings', [] );

		return [
			'total_requests' => (int) ( $stats['total_requests'] ?? 0 ),
			'total_tokens'   => (int) ( $stats['total_tokens'] ?? 0 ),
			'avg_latency_ms' => (int) ( $stats['avg_latency'] ?? 0 ),
			'today_requests' => $today_count,
			'daily_limit'    => (int) ( $settings['ai_daily_limit'] ?? 100 ),
			'period_days'    => $days,
		];
	}
}
