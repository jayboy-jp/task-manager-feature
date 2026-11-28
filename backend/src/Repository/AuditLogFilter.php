<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\AuditAction;
use DateTimeImmutable;

/** Optional filters of the audit log. `toExclusive` is exclusive: a date-only "to" arrives as the next midnight. */
final readonly class AuditLogFilter
{
    public function __construct(
        public ?int $actorId = null,
        public ?AuditAction $action = null,
        public ?string $entityType = null,
        public ?DateTimeImmutable $from = null,
        public ?DateTimeImmutable $toExclusive = null,
    ) {
    }
}
