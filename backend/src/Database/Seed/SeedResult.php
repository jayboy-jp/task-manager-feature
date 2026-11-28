<?php

declare(strict_types=1);

namespace App\Database\Seed;

/** What DemoSeeder did. Everything is zero when the data was already there. */
final readonly class SeedResult
{
    public function __construct(
        public bool $seeded,
        public int $users = 0,
        public int $tasks = 0,
        public int $auditEntries = 0,
    ) {
    }
}
