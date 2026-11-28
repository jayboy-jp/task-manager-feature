<?php

declare(strict_types=1);

namespace App\Database\Seed;

use App\Domain\Role;

/**
 * One demo account. `lastLoginDaysAgo` is null for an account that never signed in.
 * The passwords are public on purpose (README, login screen): this is demo data and the seeder refuses to run in production.
 */
final readonly class DemoUser
{
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
        public Role $role,
        public bool $active,
        public ?int $lastLoginDaysAgo,
    ) {
    }
}
