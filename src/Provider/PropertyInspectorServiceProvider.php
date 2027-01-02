<?php

declare(strict_types=1);

namespace KaririCode\PropertyInspector\Provider;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Contract\Inspection\PropertyChangeApplier;
use KaririCode\Contract\Inspection\PropertyInspector;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;

/**
 * Binds the two inspection contracts of kariricode/contract to the services
 * of this package, one instance of each for the whole container, so that a
 * sanitizer, a validator or a mapper that asks for them needs no binding of
 * the application. A contract that the container has already stays as it is:
 * the implementation that the application chose wins.
 *
 * The application lists this provider with its own. The package does not
 * declare it for discovery before 5.0.0, because an application whose
 * provider binds the contracts would stop at its next boot (ADR-016).
 *
 * Preconditions: what the application binds itself is bound before
 * register() runs.
 *
 * Thread-safety: stateless; the container owns the instances.
 *
 * Side effects: register() adds up to two bindings to the container.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\DI\BindableContainer;
 * use KaririCode\Contract\Inspection\PropertyInspector;
 * use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
 * use KaririCode\PropertyInspector\Provider\PropertyInspectorServiceProvider;
 *
 * $container = new class implements BindableContainer {
 *     private array $factories = [];
 *
 *     public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void
 *     {
 *         $this->factories[$abstract] = $concrete;
 *     }
 *
 *     public function instance(string $abstract, mixed $value): void {}
 *
 *     public function has(string $id): bool
 *     {
 *         return isset($this->factories[$id]);
 *     }
 *
 *     public function get(string $id): mixed
 *     {
 *         return $this->factories[$id]();
 *     }
 * };
 *
 * new PropertyInspectorServiceProvider()->register($container);
 *
 * assert($container->get(PropertyInspector::class) instanceof ReflectionPropertyInspector);
 * ```
 *
 * References: ADR-016; kariricode/contract DI\ServiceProvider.
 *
 * @see \KaririCode\Contract\DI\ServiceProvider
 *
 * @since 4.2.0
 *
 * @api
 */
final readonly class PropertyInspectorServiceProvider implements ServiceProvider
{
    #[\Override]
    public function register(BindableContainer $container): void
    {
        if (! $container->has(PropertyInspector::class)) {
            $container->bind(abstract: PropertyInspector::class, concrete: static fn(): PropertyInspector => new ReflectionPropertyInspector(), singleton: true);
        }

        if (! $container->has(PropertyChangeApplier::class)) {
            $container->bind(abstract: PropertyChangeApplier::class, concrete: static fn(): PropertyChangeApplier => new ReflectionChangeApplier(), singleton: true);
        }
    }

    #[\Override]
    public function boot(): void {}
}
