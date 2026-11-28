<?php

declare(strict_types=1);

namespace App\Repository;

/** A usable (unused, unexpired) password reset token. */
final readonly class PasswordResetTokenRow
{
    public function __construct(
        public int $id,
        public int $userId,
    ) {
    }
}
