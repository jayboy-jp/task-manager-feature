<?php

declare(strict_types=1);

namespace App\Database\Seed;

/** What BulkSeeder created, plus the two users the EXPLAIN evidence is usually run for. */
final readonly class BulkSeedResult
{
    public function __construct(
        public int $users,
        public int $tasks,
        public int $auditEntries,
        public int $heaviestUserId,
        public int $typicalUserId,
    ) {
    }
}
