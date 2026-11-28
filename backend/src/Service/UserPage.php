<?php

declare(strict_types=1);

namespace App\Service;

/**
 * One page of the admin user list.
 */
final readonly class UserPage
{
    /**
     * @param list<AdminUserView> $users
     * @param int                 $total users matching the filters, before pagination
     */
    public function __construct(
        public array $users,
        public int $total,
    ) {
    }
}
