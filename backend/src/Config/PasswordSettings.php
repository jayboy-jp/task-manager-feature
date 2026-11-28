<?php

declare(strict_types=1);

namespace App\Config;

/** Password hashing cost and the lifetime of reset links. */
final readonly class PasswordSettings
{
    public function __construct(
        public int $resetTtlSeconds,
        public int $argon2MemoryKib,
        public int $argon2TimeCost,
        public int $bcryptCost,
    ) {
    }
}
