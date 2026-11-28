<?php

declare(strict_types=1);

namespace App\Config;

final readonly class RefreshSettings
{
    public function __construct(
        public int $ttlSeconds,
        public int $absoluteTtlSeconds,
        public int $reuseLeewaySeconds,
    ) {
    }
}
