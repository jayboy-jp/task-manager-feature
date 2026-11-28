<?php

declare(strict_types=1);

namespace App\Config;

final readonly class JwtSettings
{
    public function __construct(
        #[\SensitiveParameter]
        public string $secret,
        public int $accessTtlSeconds,
        public string $issuer,
        public string $audience,
        public int $leewaySeconds,
    ) {
    }
}
