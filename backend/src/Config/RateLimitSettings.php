<?php

declare(strict_types=1);

namespace App\Config;

use App\Security\RateLimitPolicy;

final readonly class RateLimitSettings
{
    /** @param array<string, array{max: int, window: int}> $limits keyed by RateLimitPolicy value */
    public function __construct(
        public bool $enabled,
        private array $limits,
    ) {
    }

    /** @return array{max: int, window: int} allowed hits per fixed window of $window seconds */
    public function limit(RateLimitPolicy $policy): array
    {
        return $this->limits[$policy->value];
    }
}
