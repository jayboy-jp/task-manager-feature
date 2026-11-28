<?php

declare(strict_types=1);

namespace App\Config;

final readonly class HttpSettings
{
    /** @param list<string> $corsAllowedOrigins exact origins, no wildcard */
    public function __construct(
        public array $corsAllowedOrigins,
        public int $maxBodyBytes,
    ) {
    }
}
