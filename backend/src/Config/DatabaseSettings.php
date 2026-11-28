<?php

declare(strict_types=1);

namespace App\Config;

final readonly class DatabaseSettings
{
    public function __construct(
        public string $host,
        public int $port,
        public string $name,
        public string $user,
        #[\SensitiveParameter]
        public string $password,
        public ?string $sslCa,
    ) {
    }
}
