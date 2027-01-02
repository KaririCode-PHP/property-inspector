<?php

declare(strict_types=1);

namespace KaririCode\PropertyInspector\Tests\Fixture;

use Closure;
use KaririCode\Contract\DI\BindableContainer;
use LogicException;
use Override;

/**
 * Container that keeps what a provider binds, with the lifetime it asked for.
 * Example: `new PropertyInspectorServiceProvider()->register($container = new RecordedBindings());`
 */
final class RecordedBindings implements BindableContainer
{
    /** @var array<string, bool> the ids in the order they were bound, each with whether it is shared */
    public private(set) array $shared = [];

    /** @var array<string, Closure(): mixed> */
    private array $factories = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    #[Override]
    public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void
    {
        if ($this->has($abstract) || ! $concrete instanceof Closure) {
            throw new LogicException("{$abstract} is bound already, or not to a closure.");
        }

        $this->factories[$abstract] = $concrete;
        $this->shared[$abstract] = $singleton;
    }

    #[Override]
    public function instance(string $abstract, mixed $value): void
    {
        $this->instances[$abstract] = $value;
    }

    #[Override]
    public function has(string $id): bool
    {
        return isset($this->factories[$id]) || isset($this->instances[$id]);
    }

    #[Override]
    public function get(string $id): mixed
    {
        return $this->instances[$id] ??= $this->factories[$id]();
    }
}
