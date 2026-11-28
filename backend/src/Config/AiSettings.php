<?php

declare(strict_types=1);

namespace App\Config;

final readonly class AiSettings
{
    public const PROVIDER_AUTO = 'auto';
    public const PROVIDER_CLAUDE = 'claude';
    public const PROVIDER_HEURISTIC = 'heuristic';

    /** @param string $provider one of the PROVIDER_* constants (validated by Settings) */
    public function __construct(
        public string $provider,
        #[\SensitiveParameter]
        public ?string $apiKey,
        public string $model,
        public int $timeoutSeconds,
    ) {
    }
}
