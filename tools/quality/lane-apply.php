<?php

declare(strict_types=1);

/*
 * The workload of the lane property-apply, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): kariricode/sanitizer and
 * kariricode/transformer write the processed values of a request's object to a
 * copy through applyChanges(), so the applier runs on the request path. Devkit
 * passes the number of passes in $argv[1] and counts the instructions of one
 * steady pass. A pass applies two changes to 1,000 readonly objects of six
 * properties; it reads every copy (E-094), and a run whose total differs from
 * the expected one fails (ADR-015).
 */

use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// applier, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_OBJECTS = 1_000;

if (!class_exists(LaneProfile::class, false)) {
    final readonly class LaneProfile
    {
        public function __construct(
            public string $email,
            public string $name,
            public int $age,
            public string $locale,
            public bool $terms,
            public ?string $referrer = null,
        ) {}
    }
}

$passes = (int) ($argv[1] ?? 1);

$objects = [];
$changes = [];
for ($index = 0; $index < LANE_OBJECTS; ++$index) {
    $objects[] = new LaneProfile(email: sprintf('  User%04d@Example.ORG ', $index), name: sprintf(' user %04d ', $index), age: 30, locale: 'pt-BR', terms: true);
    $changes[] = ['email' => sprintf('user%04d@example.org', $index), 'name' => sprintf('User %04d', $index)];
}

$applier = new ReflectionChangeApplier();
$characters = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($objects as $index => $object) {
        $copy = $applier->applyChanges($object, $changes[$index]);
        $characters += $copy instanceof LaneProfile ? strlen($copy->email) + strlen($copy->name) : 0;
    }
}

// 'user0000@example.org' and 'User 0000' are 20 and 9 characters long.
if ($characters !== $passes * LANE_OBJECTS * 29) {
    fwrite(STDERR, sprintf("The lane wrote %d characters in %d passes.\n", $characters, $passes));
    exit(1);
}
