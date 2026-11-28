<?php

declare(strict_types=1);

namespace App\Security;

use DateTimeImmutable;

/**
 * A refresh token as handed to the client: the plain secret (shown once, only its SHA-256 is stored) and the
 * instant the cookie should stop being sent.
 */
final readonly class IssuedRefreshToken
{
    public function __construct(
        public string $plain,
        public DateTimeImmutable $expiresAt,
    ) {
    }
}
