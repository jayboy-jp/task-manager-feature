<?php

declare(strict_types=1);

namespace App\Ai;

/**
 * The outcome of provider selection (docs/architecture.md, section 7.1): which assistant answers, which one
 * (if any) takes over when it fails, and what GET /ai/status reports.
 */
final readonly class AiProviderSelection
{
    public function __construct(
        public ?TaskAssistant $primary,
        public ?TaskAssistant $fallback,
        public string $provider,
        public bool $enabled,
        public ?string $model,
    ) {
    }
}
