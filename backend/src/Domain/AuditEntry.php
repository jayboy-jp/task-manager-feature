<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A row of `audit_logs` plus the actor's current name and e-mail (null when the event had no actor). */
final readonly class AuditEntry
{
    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     * @param array<string, mixed>|null $metadata
     */
    public function __construct(
        public int $id,
        public ?int $actorId,
        public ?string $actorName,
        public ?string $actorEmail,
        public AuditAction $action,
        public string $entityType,
        public ?int $entityId,
        public ?array $before,
        public ?array $after,
        public ?array $metadata,
        public ?string $ip,
        public ?string $userAgent,
        public ?string $requestId,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
