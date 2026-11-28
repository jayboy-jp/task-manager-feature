<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** An account as stored in `users`, joined with its role name. Never serialised directly (see UserPresenter). */
final readonly class User
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        #[\SensitiveParameter]
        public string $passwordHash,
        public Role $role,
        public bool $isActive,
        public ?DateTimeImmutable $tokensValidAfter,
        public ?DateTimeImmutable $lastLoginAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }
}
