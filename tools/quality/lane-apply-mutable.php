<?php

declare(strict_types=1);

// Run the same workload with declared-state checks enabled.
final class LaneProfile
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

require __DIR__ . '/lane-apply.php';
