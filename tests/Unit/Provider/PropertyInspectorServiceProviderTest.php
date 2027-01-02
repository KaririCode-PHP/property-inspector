<?php

declare(strict_types=1);

namespace KaririCode\PropertyInspector\Tests\Unit\Provider;

use KaririCode\Contract\Inspection\PropertyChangeApplier;
use KaririCode\Contract\Inspection\PropertyInspector;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\PropertyInspector\Provider\PropertyInspectorServiceProvider;
use KaririCode\PropertyInspector\Tests\Fixture\RecordedBindings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(PropertyInspectorServiceProvider::class)]
final class PropertyInspectorServiceProviderTest extends TestCase
{
    #[Test]
    public function bothContractsGetTheServicesOfThePackageSharedByTheContainer(): void
    {
        $container = new RecordedBindings();

        new PropertyInspectorServiceProvider()->register($container);

        self::assertSame([PropertyInspector::class => true, PropertyChangeApplier::class => true], $container->shared);
        self::assertInstanceOf(ReflectionPropertyInspector::class, $container->get(PropertyInspector::class));
        self::assertInstanceOf(ReflectionChangeApplier::class, $container->get(PropertyChangeApplier::class));
    }

    /**
     * @param class-string $chosen
     * @param class-string $other
     */
    #[Test]
    #[TestWith([PropertyInspector::class, PropertyChangeApplier::class])]
    #[TestWith([PropertyChangeApplier::class, PropertyInspector::class])]
    public function whatTheApplicationBoundStaysAsItIs(string $chosen, string $other): void
    {
        $container = new RecordedBindings();
        $container->instance($chosen, $own = new \stdClass());

        new PropertyInspectorServiceProvider()->register($container);

        self::assertSame($own, $container->get($chosen));
        self::assertSame([$other => true], $container->shared);
    }

    #[Test]
    public function aSecondRegistrationAndTheBootChangeNothing(): void
    {
        $container = new RecordedBindings();
        $provider = new PropertyInspectorServiceProvider();
        $provider->register($container);
        $inspector = $container->get(PropertyInspector::class);

        $provider->register($container);
        $provider->boot();

        self::assertCount(2, $container->shared);
        self::assertSame($inspector, $container->get(PropertyInspector::class));
    }
}
