<?php
/**
 * Service Container.
 *
 * Lightweight PSR-11-inspired service container for dependency injection.
 * Avoids bringing in full PSR-11 packages to keep the plugin self-contained
 * and WordPress.org compliant.
 *
 * @package SafeUpdateAI\Core
 */

declare(strict_types=1);

namespace SafeUpdateAI\Core;

use Closure;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service container with singleton and factory binding support.
 *
 * Supports:
 * - Singleton bindings (resolved once, cached)
 * - Factory bindings (resolved fresh each call)
 * - Automatic constructor injection via reflection
 * - Alias resolution
 */
class Container {

	/**
	 * Singleton instance.
	 *
	 * @var Container|null
	 */
	private static ?Container $instance = null;

	/**
	 * Registered bindings.
	 *
	 * @var array<string, array{resolver: Closure, singleton: bool}>
	 */
	private array $bindings = [];

	/**
	 * Resolved singleton instances.
	 *
	 * @var array<string, mixed>
	 */
	private array $instances = [];

	/**
	 * Alias map (alias => abstract).
	 *
	 * @var array<string, string>
	 */
	private array $aliases = [];

	/**
	 * Classes currently being resolved (for circular dependency detection).
	 *
	 * @var array<string, bool>
	 */
	private array $resolving = [];

	/**
	 * Private constructor — use getInstance().
	 */
	private function __construct() {}

	/**
	 * Get the singleton container instance.
	 *
	 * @return static
	 */
	public static function getInstance(): static {
		if ( null === static::$instance ) {
			static::$instance = new static();
		}

		return static::$instance;
	}

	/**
	 * Bootstrap the container with all plugin service registrations.
	 *
	 * @return void
	 */
	public function bootstrap(): void {
		( new ServiceProvider( $this ) )->register();
	}

	/**
	 * Bind an abstract to a concrete resolver.
	 *
	 * @param string  $abstract  The abstract class or interface name.
	 * @param Closure $resolver  Closure that returns the concrete instance.
	 * @param bool    $singleton Whether to cache the resolved instance.
	 *
	 * @return void
	 */
	public function bind( string $abstract, Closure $resolver, bool $singleton = false ): void {
		$this->bindings[ $abstract ] = [
			'resolver'  => $resolver,
			'singleton' => $singleton,
		];
	}

	/**
	 * Register a singleton binding.
	 *
	 * @param string  $abstract The abstract class or interface name.
	 * @param Closure $resolver Closure that returns the concrete instance.
	 *
	 * @return void
	 */
	public function singleton( string $abstract, Closure $resolver ): void {
		$this->bind( $abstract, $resolver, true );
	}

	/**
	 * Register an existing instance as a singleton.
	 *
	 * @param string $abstract The abstract class or interface name.
	 * @param mixed  $instance The concrete instance.
	 *
	 * @return void
	 */
	public function instance( string $abstract, mixed $instance ): void {
		$this->instances[ $abstract ] = $instance;
	}

	/**
	 * Register an alias for an abstract.
	 *
	 * @param string $alias    The alias name.
	 * @param string $abstract The abstract class or interface name.
	 *
	 * @return void
	 */
	public function alias( string $alias, string $abstract ): void {
		$this->aliases[ $alias ] = $abstract;
	}

	/**
	 * Resolve a binding from the container.
	 *
	 * @template T
	 * @param    class-string<T>|string $abstract The abstract to resolve.
	 *
	 * @return T|mixed
	 *
	 * @throws RuntimeException If the class cannot be resolved.
	 */
	public function make( string $abstract ): mixed {
		// Resolve aliases.
		$abstract = $this->aliases[ $abstract ] ?? $abstract;

		// Return cached singleton instance.
		if ( isset( $this->instances[ $abstract ] ) ) {
			return $this->instances[ $abstract ];
		}

		// Detect circular dependencies.
		if ( isset( $this->resolving[ $abstract ] ) ) {
			throw new RuntimeException(
				sprintf( '[SafeUpdate AI] Circular dependency detected while resolving: %s', $abstract )
			);
		}

		$this->resolving[ $abstract ] = true;

		try {
			$instance = $this->resolve( $abstract );
		} finally {
			unset( $this->resolving[ $abstract ] );
		}

		// Cache singleton instances.
		if ( isset( $this->bindings[ $abstract ] ) && $this->bindings[ $abstract ]['singleton'] ) {
			$this->instances[ $abstract ] = $instance;
		}

		return $instance;
	}

	/**
	 * Check if an abstract is registered in the container.
	 *
	 * @param string $abstract The abstract to check.
	 *
	 * @return bool
	 */
	public function has( string $abstract ): bool {
		$abstract = $this->aliases[ $abstract ] ?? $abstract;

		return isset( $this->bindings[ $abstract ] ) || isset( $this->instances[ $abstract ] );
	}

	/**
	 * Resolve the abstract to a concrete instance.
	 *
	 * @param string $abstract The abstract to resolve.
	 *
	 * @return mixed
	 *
	 * @throws RuntimeException If resolution fails.
	 */
	private function resolve( string $abstract ): mixed {
		// Use registered resolver if available.
		if ( isset( $this->bindings[ $abstract ] ) ) {
			return ( $this->bindings[ $abstract ]['resolver'] )( $this );
		}

		// Attempt automatic class resolution via reflection.
		if ( class_exists( $abstract ) ) {
			return $this->build( $abstract );
		}

		throw new RuntimeException(
			sprintf( '[SafeUpdate AI] Unable to resolve: %s — no binding registered and class does not exist.', $abstract )
		);
	}

	/**
	 * Automatically build a class by resolving its constructor dependencies.
	 *
	 * @param string $concrete The concrete class to instantiate.
	 *
	 * @return mixed
	 *
	 * @throws RuntimeException If a constructor parameter cannot be resolved.
	 */
	private function build( string $concrete ): mixed {
		$reflector = new \ReflectionClass( $concrete );

		if ( ! $reflector->isInstantiable() ) {
			throw new RuntimeException(
				sprintf( '[SafeUpdate AI] Class %s is not instantiable.', $concrete )
			);
		}

		$constructor = $reflector->getConstructor();

		// No constructor — instantiate directly.
		if ( null === $constructor ) {
			return new $concrete();
		}

		$dependencies = [];

		foreach ( $constructor->getParameters() as $parameter ) {
			$type = $parameter->getType();

			if ( $type instanceof \ReflectionNamedType && ! $type->isBuiltin() ) {
				// Resolve typed dependency.
				$dependencies[] = $this->make( $type->getName() );
			} elseif ( $parameter->isDefaultValueAvailable() ) {
				// Use default value for optional parameters.
				$dependencies[] = $parameter->getDefaultValue();
			} elseif ( $parameter->isOptional() ) {
				$dependencies[] = null;
			} else {
				throw new RuntimeException(
					sprintf(
						'[SafeUpdate AI] Cannot resolve parameter $%s for class %s.',
						$parameter->getName(),
						$concrete
					)
				);
			}
		}

		return $reflector->newInstanceArgs( $dependencies );
	}
}
