<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\AuditAction;

/** An audit entry about to be inserted. `before`, `after` and `metadata` are JSON-encodable maps. */
final readonly class AuditEntryDraft
{
    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     * @param array<string, mixed>|null $metadata
     */
    public function __construct(
        public AuditAction $action,
        public ?int $actorId,
        public string $entityType,
        public ?int $entityId,
        public ?array $before = null,
        public ?array $after = null,
        public ?array $metadata = null,
        public ?string $ip = null,
        public ?string $userAgent = null,
        public ?string $requestId = null,
    ) {
    }
}
