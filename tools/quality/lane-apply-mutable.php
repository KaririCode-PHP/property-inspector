<?php

declare(strict_types=1);

/*
 * The workload of the lane property-apply-mutable, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): ReflectionChangeApplier::applyChanges()
 * for objects of a class that is not readonly. Only such an object can hold
 * dynamic properties or the hidden state of an internal ancestor, so only here
 * does the applier look for them; the lane property-apply does not see that
 * cost. Devkit passes the number of passes in $argv[1] and counts the
 * instructions of one steady pass. A pass copies 1,000 objects of a class and
 * its parent with two changed properties each; it reads every copy (E-094), and
 * a run whose total differs from the expected one fails.
 */

use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// applier, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_OBJECTS = 1_000;

if (!class_exists(LaneAccount::class, false)) {
    class LaneRecord
    {
        private string $origin = 'import';

        public function origin(): string
        {
            return $this->origin;
        }
    }

    final class LaneAccount extends LaneRecord
    {
        public function __construct(
            public string $email,
            public string $name,
            protected int $age,
            private string $locale,
            public bool $terms,
            public ?string $referrer = null,
        ) {}

        public function label(): string
        {
            return $this->locale . $this->age;
        }
    }
}

$passes = (int) ($argv[1] ?? 1);

$objects = [];
$changes = [];
for ($index = 0; $index < LANE_OBJECTS; ++$index) {
    $objects[] = new LaneAccount(email: sprintf('  User%04d@Example.ORG ', $index), name: sprintf(' user %04d ', $index), age: 30, locale: 'pt-BR', terms: true);
    $changes[] = ['email' => sprintf('user%04d@example.org', $index), 'name' => sprintf('User %04d', $index)];
}

$applier = new ReflectionChangeApplier();
$characters = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($objects as $index => $object) {
        $copy = $applier->applyChanges($object, $changes[$index]);
        $characters += $copy instanceof LaneAccount ? strlen($copy->email) + strlen($copy->name) + strlen($copy->label()) + strlen($copy->origin()) : 0;
    }
}

// 'user0000@example.org', 'User 0000', 'pt-BR30' and 'import' are 20, 9, 7 and 6 characters long.
if ($characters !== $passes * LANE_OBJECTS * 42) {
    fwrite(STDERR, sprintf("The lane wrote %d characters in %d passes.\n", $characters, $passes));
    exit(1);
}
