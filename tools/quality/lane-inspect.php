<?php

declare(strict_types=1);

/*
 * The workload of the lane property-inspect, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): kariricode/validator reads the #[Validate]
 * attributes of a request's object through inspect(), so the inspector runs on
 * the request path. Devkit passes the number of passes in $argv[1] and counts
 * the instructions of one steady pass. A pass inspects 1,000 objects of a class
 * with six properties, four of them with an attribute, after the warmup pass
 * has analyzed the class once; the handler reads every value (E-094), and a run
 * whose total differs from the expected one fails (ADR-015).
 */

use KaririCode\Contract\Inspection\PropertyAttributeHandler;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// inspector, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_OBJECTS = 1_000;

#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class LaneRule
{
    public function __construct(
        public string $name,
    ) {}
}

final readonly class LaneSignup
{
    public function __construct(
        #[LaneRule('email')]
        public string $email,
        #[LaneRule('length')]
        public string $name,
        #[LaneRule('range')]
        public int $age,
        public string $locale,
        #[LaneRule('required')]
        public bool $terms,
        public ?string $referrer = null,
    ) {}
}

final class LaneCounter implements PropertyAttributeHandler
{
    public int $attributes = 0;

    public int $characters = 0;

    public function handleAttribute(string $propertyName, object $attribute, mixed $value): void
    {
        ++$this->attributes;
        $this->characters += is_string($value) ? strlen($value) : 0;
    }
}

$passes = (int) ($argv[1] ?? 1);

$objects = [];
for ($index = 0; $index < LANE_OBJECTS; ++$index) {
    $objects[] = new LaneSignup(email: sprintf('user%04d@example.org', $index), name: sprintf('User %04d', $index), age: 30, locale: 'pt-BR', terms: true);
}

$inspector = new ReflectionPropertyInspector();
$counter = new LaneCounter();
for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($objects as $object) {
        $inspector->inspect($object, LaneRule::class, $counter);
    }
}

// 'user0000@example.org' and 'User 0000' are 20 and 9 characters long.
if ($counter->attributes !== $passes * LANE_OBJECTS * 4 || $counter->characters !== $passes * LANE_OBJECTS * 29) {
    fwrite(STDERR, sprintf("The lane read %d attributes and %d characters in %d passes.\n", $counter->attributes, $counter->characters, $passes));
    exit(1);
}
