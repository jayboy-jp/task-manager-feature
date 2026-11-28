<?php

declare(strict_types=1);

namespace App\Security;

/** Result of a successful rotation: whose session it is and the successor token to send back. */
final readonly class RotatedRefreshToken
{
    public function __construct(
        public int $userId,
        public IssuedRefreshToken $token,
    ) {
    }
}
