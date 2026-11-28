<?php

declare(strict_types=1);

namespace App\Http\Presenter;

use App\Domain\AuditEntry;
use App\Support\Time;

/**
 * Shapes an audit entry as the AuditLog schema of docs/openapi.yaml.
 */
final class AuditLogPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(AuditEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'action' => $entry->action->value,
            'entity_type' => $entry->entityType,
            'entity_id' => $entry->entityId,
            // Null when the event has no authenticated actor or the actor account was deleted
            // (the foreign key is ON DELETE SET NULL, the log outlives the user).
            'actor' => $entry->actorId === null ? null : [
                'id' => $entry->actorId,
                'name' => $entry->actorName,
                'email' => $entry->actorEmail,
            ],
            'before' => $entry->before,
            'after' => $entry->after,
            'metadata' => $entry->metadata,
            'ip' => $entry->ip,
            'user_agent' => $entry->userAgent,
            'request_id' => $entry->requestId,
            'created_at' => Time::toIso($entry->createdAt),
        ];
    }
}
