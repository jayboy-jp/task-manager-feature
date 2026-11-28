<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\User;

/**
 * A user as the admin screens see it: the account plus the number of tasks it owns.
 */
final readonly class AdminUserView
{
    /**
     * @param array<string, int> $taskCounts todo, in-progress, done and total, zero-filled
     */
    public function __construct(
        public User $user,
        public array $taskCounts,
    ) {
    }
}
