<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\User;
use DateTimeImmutable;

/** What a successful sign-in, registration, refresh or password change hands to the controller. */
final readonly class AuthSession
{
    public function __construct(
        public User $user,
        public string $accessToken,
        public int $expiresIn,
        #[\SensitiveParameter]
        public string $refreshToken,
        public DateTimeImmutable $refreshExpiresAt,
    ) {
    }
}
