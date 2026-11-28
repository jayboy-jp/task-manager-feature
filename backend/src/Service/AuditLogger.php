<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\AuditAction;
use App\Domain\User;
use App\Repository\AuditEntryDraft;
use App\Repository\AuditLogRepository;
use App\Support\RequestContext;

/**
 * Writes audit entries. It never opens a transaction: callers invoke it inside the
 * transaction of the change being audited, so the entry exists if and only if the
 * change was committed. The actor is explicit (null for unauthenticated events such
 * as a login lockout); only the request metadata is read from the ambient context.
 */
final class AuditLogger
{
    public function __construct(
        private readonly AuditLogRepository $repository,
        private readonly RequestContext $context,
    ) {
    }

    /**
     * @param array<string, mixed>|null $before only the changed fields (a full snapshot for deletions)
     * @param array<string, mixed>|null $after
     * @param array<string, mixed>|null $metadata context that is neither before nor after
     */
    public function record(
        AuditAction $action,
        ?User $actor,
        string $entityType,
        ?int $entityId,
        ?array $before = null,
        ?array $after = null,
        ?array $metadata = null,
    ): void {
        $this->repository->insert(new AuditEntryDraft(
            action: $action,
            actorId: $actor?->id,
            entityType: $entityType,
            entityId: $entityId,
            before: $before,
            after: $after,
            metadata: $metadata,
            ip: $this->context->ip,
            userAgent: $this->context->userAgent,
            requestId: $this->context->requestId,
        ));
    }
}
