<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeImmutable;

/** One row of refresh_tokens (the hash itself is never read back). */
final readonly class RefreshTokenRow
{
    public function __construct(
        public int $id,
        public int $userId,
        public string $familyId,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $expiresAt,
        public DateTimeImmutable $familyExpiresAt,
        public ?DateTimeImmutable $rotatedAt,
        public ?DateTimeImmutable $revokedAt,
    ) {
    }
}
