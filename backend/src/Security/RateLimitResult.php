<?php

declare(strict_types=1);

namespace App\Security;

/** Outcome of one rate-limit hit. `retryAfter` is the seconds until the window rolls over (at least 1). */
final readonly class RateLimitResult
{
    public function __construct(
        public bool $allowed,
        public int $hits,
        public int $limit,
        public int $retryAfter,
    ) {
    }
}
