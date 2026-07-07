<?php
/**
 * Service Provider — registers all plugin services into the container.
 *
 * Central registration point following the service-provider pattern.
 * Each domain registers its own services here, keeping bootstrap clean.
 *
 * @package SafeUpdateAI\Core
 */

declare(strict_types=1);

namespace SafeUpdateAI\Core;

use SafeUpdateAI\AI\Contracts\AIProviderInterface;
use SafeUpdateAI\AI\Services\AIService;
use SafeUpdateAI\AI\Services\AIProviderFactory;
use SafeUpdateAI\AI\Services\AIExplanationEngine;
use SafeUpdateAI\API\RestApiRegistrar;
use SafeUpdateAI\Conflicts\ConflictScanner;
use SafeUpdateAI\Conflicts\RuleBasedAnalyzer;
use SafeUpdateAI\Database\DatabaseManager;
use SafeUpdateAI\Health\SiteHealthAnalyzer;
use SafeUpdateAI\Logs\LogManager;
use SafeUpdateAI\Monitoring\TelemetryCollector;
use SafeUpdateAI\Reports\ReportGenerator;
use SafeUpdateAI\Rollback\RollbackEngine;
use SafeUpdateAI\Rollback\RollbackValidator;
use SafeUpdateAI\Security\CapabilityManager;
use SafeUpdateAI\Security\EncryptedOptions;
use SafeUpdateAI\Services\EmailNotificationService;
use SafeUpdateAI\Services\ExplanationService;
use SafeUpdateAI\Services\NativeExplanationEngine;
use SafeUpdateAI\Updates\UpdateOrchestrator;
use SafeUpdateAI\Updates\UpdateSimulator;
use SafeUpdateAI\Updates\UpdateRiskAnalyzer;
use SafeUpdateAI\Admin\AdminMenu;
use SafeUpdateAI\Admin\AssetEnqueuer;

/**
 * Service provider for all plugin dependencies.
 */
class ServiceProvider {

	/**
	 * Container instance.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Constructor.
	 *
	 * @param Container $container The service container.
	 */
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Register all services.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->registerCore();
		$this->registerSecurity();
		$this->registerDatabase();
		$this->registerLogging();
		$this->registerUpdates();
		$this->registerRollback();
		$this->registerConflicts();
		$this->registerHealth();
		$this->registerAI();
		$this->registerAPI();
		$this->registerAdmin();
		$this->registerMonitoring();
		$this->registerReports();
		$this->registerNotifications();
	}

	/**
	 * Register core services.
	 *
	 * @return void
	 */
	private function registerCore(): void {
		$this->container->singleton(
			Plugin::class,
			fn( Container $c ) => new Plugin( $c )
		);
	}

	/**
	 * Register security services.
	 *
	 * @return void
	 */
	private function registerSecurity(): void {
		$this->container->singleton(
			CapabilityManager::class,
			fn() => new CapabilityManager()
		);

		$this->container->singleton(
			EncryptedOptions::class,
			fn() => new EncryptedOptions()
		);
	}

	/**
	 * Register database services.
	 *
	 * @return void
	 */
	private function registerDatabase(): void {
		$this->container->singleton(
			DatabaseManager::class,
			fn() => new DatabaseManager()
		);
	}

	/**
	 * Register logging services.
	 *
	 * @return void
	 */
	private function registerLogging(): void {
		$this->container->singleton(
			LogManager::class,
			fn( Container $c ) => new LogManager(
				$c->make( DatabaseManager::class )
			)
		);
	}

	/**
	 * Register update-related services.
	 *
	 * @return void
	 */
	private function registerUpdates(): void {
		$this->container->singleton(
			UpdateRiskAnalyzer::class,
			fn( Container $c ) => new UpdateRiskAnalyzer(
				$c->make( DatabaseManager::class ),
				$c->make( LogManager::class )
			)
		);

		$this->container->singleton(
			UpdateSimulator::class,
			fn( Container $c ) => new UpdateSimulator(
				$c->make( UpdateRiskAnalyzer::class ),
				$c->make( LogManager::class )
			)
		);

		$this->container->singleton(
			UpdateOrchestrator::class,
			fn( Container $c ) => new UpdateOrchestrator(
				$c->make( RollbackEngine::class ),
				$c->make( UpdateSimulator::class ),
				$c->make( UpdateRiskAnalyzer::class ),
				$c->make( LogManager::class ),
				$c->make( DatabaseManager::class )
			)
		);
	}

	/**
	 * Register rollback services.
	 *
	 * @return void
	 */
	private function registerRollback(): void {
		$this->container->singleton(
			RollbackValidator::class,
			fn( Container $c ) => new RollbackValidator(
				$c->make( LogManager::class )
			)
		);

		$this->container->singleton(
			RollbackEngine::class,
			fn( Container $c ) => new RollbackEngine(
				$c->make( DatabaseManager::class ),
				$c->make( RollbackValidator::class ),
				$c->make( LogManager::class )
			)
		);
	}

	/**
	 * Register conflict detection services.
	 *
	 * @return void
	 */
	private function registerConflicts(): void {
		$this->container->singleton(
			RuleBasedAnalyzer::class,
			fn( Container $c ) => new RuleBasedAnalyzer(
				$c->make( LogManager::class )
			)
		);

		$this->container->singleton(
			ConflictScanner::class,
			fn( Container $c ) => new ConflictScanner(
				$c->make( RuleBasedAnalyzer::class ),
				$c->make( DatabaseManager::class ),
				$c->make( LogManager::class )
			)
		);
	}

	/**
	 * Register site health services.
	 *
	 * @return void
	 */
	private function registerHealth(): void {
		$this->container->singleton(
			SiteHealthAnalyzer::class,
			fn( Container $c ) => new SiteHealthAnalyzer(
				$c->make( DatabaseManager::class ),
				$c->make( LogManager::class )
			)
		);
	}

	/**
	 * Register AI services.
	 *
	 * @return void
	 */
	private function registerAI(): void {
		$this->container->singleton(
			AIProviderFactory::class,
			fn( Container $c ) => new AIProviderFactory(
				$c->make( EncryptedOptions::class ),
				$c->make( LogManager::class )
			)
		);

		$this->container->singleton(
			AIService::class,
			fn( Container $c ) => new AIService(
				$c->make( AIProviderFactory::class ),
				$c->make( EncryptedOptions::class ),
				$c->make( LogManager::class )
			)
		);

		$this->container->singleton(
			NativeExplanationEngine::class,
			fn( Container $c ) => new NativeExplanationEngine(
				$c->make( RuleBasedAnalyzer::class ),
				$c->make( LogManager::class )
			)
		);

		$this->container->singleton(
			AIExplanationEngine::class,
			fn( Container $c ) => new AIExplanationEngine(
				$c->make( AIService::class ),
				$c->make( LogManager::class )
			)
		);

		$this->container->singleton(
			ExplanationService::class,
			fn( Container $c ) => new ExplanationService(
				$c->make( NativeExplanationEngine::class ),
				$c->make( AIExplanationEngine::class ),
				$c->make( EncryptedOptions::class )
			)
		);
	}

	/**
	 * Register REST API.
	 *
	 * @return void
	 */
	private function registerAPI(): void {
		$this->container->singleton(
			RestApiRegistrar::class,
			fn( Container $c ) => new RestApiRegistrar( $c )
		);
	}

	/**
	 * Register admin services.
	 *
	 * @return void
	 */
	private function registerAdmin(): void {
		$this->container->singleton(
			AdminMenu::class,
			fn( Container $c ) => new AdminMenu(
				$c->make( CapabilityManager::class )
			)
		);

		$this->container->singleton(
			AssetEnqueuer::class,
			fn() => new AssetEnqueuer()
		);
	}

	/**
	 * Register monitoring and telemetry services.
	 *
	 * @return void
	 */
	private function registerMonitoring(): void {
		$this->container->singleton(
			TelemetryCollector::class,
			fn( Container $c ) => new TelemetryCollector(
				$c->make( DatabaseManager::class ),
				$c->make( LogManager::class )
			)
		);
	}

	/**
	 * Register notification services.
	 *
	 * @return void
	 */
	private function registerNotifications(): void {
		$this->container->singleton(
			EmailNotificationService::class,
			fn( Container $c ) => new EmailNotificationService(
				$c->make( LogManager::class )
			)
		);
	}

	/**
	 * Register reporting services.
	 *
	 * @return void
	 */
	private function registerReports(): void {
		$this->container->singleton(
			ReportGenerator::class,
			fn( Container $c ) => new ReportGenerator(
				$c->make( DatabaseManager::class ),
				$c->make( SiteHealthAnalyzer::class ),
				$c->make( ConflictScanner::class ),
				$c->make( LogManager::class )
			)
		);
	}
}
