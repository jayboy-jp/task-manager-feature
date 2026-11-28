<?php

declare(strict_types=1);

namespace App\Security;

use App\Domain\Role;
use DateTimeImmutable;

/**
 * The verified contents of an access token. Everything here is what the token
 * *claimed* when it was issued: the role in particular is informational, the
 * authoritative role is always re-read from the database (see AuthMiddleware).
 */
final readonly class AccessClaims
{
    public function __construct(
        public int $userId,
        public Role $role,
        public DateTimeImmutable $issuedAt,
        public DateTimeImmutable $expiresAt,
        public string $jti,
    ) {
    }
}
