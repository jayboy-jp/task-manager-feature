<?php

declare(strict_types=1);

namespace App\Security;

use DateTimeImmutable;

/** A freshly signed access token plus the metadata the login response needs. */
final readonly class IssuedAccessToken
{
    public function __construct(
        public string $token,
        public int $expiresIn,
        public string $jti,
        public DateTimeImmutable $issuedAt,
    ) {
    }
}
