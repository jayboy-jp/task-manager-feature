<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\AuditAction;
use App\Domain\AuditEntry;
use App\Http\Pagination;
use App\Support\Time;
use PDO;

/**
 * Append-only audit trail: this class has INSERT and SELECT, never UPDATE or DELETE.
 * Query shapes follow Q8 of docs/queries.sql (newest first, optional filters).
 */
final class AuditLogRepository
{
    private const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function insert(AuditEntryDraft $draft): void
    {
        $this->pdo->prepare(
            'INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, before_data, after_data, metadata, ip, user_agent, request_id)
             VALUES (:actor_id, :action, :entity_type, :entity_id, :before_data, :after_data, :metadata, :ip, :user_agent, :request_id)'
        )->execute([
            'actor_id' => $draft->actorId,
            'action' => $draft->action->value,
            'entity_type' => $draft->entityType,
            'entity_id' => $draft->entityId,
            'before_data' => $this->encode($draft->before),
            'after_data' => $this->encode($draft->after),
            'metadata' => $this->encode($draft->metadata),
            // Column widths of migration 0004: never let an oversized header break the transaction being audited.
            'ip' => $draft->ip === null ? null : mb_substr($draft->ip, 0, 45),
            'user_agent' => $draft->userAgent === null ? null : mb_substr($draft->userAgent, 0, 255),
            'request_id' => $draft->requestId === null ? null : mb_substr($draft->requestId, 0, 64),
        ]);
    }

    /** @return list<AuditEntry> */
    public function search(AuditLogFilter $filter, Pagination $pagination): array
    {
        [$where, $params] = $this->predicates($filter);

        $statement = $this->pdo->prepare(
            'SELECT a.id, a.actor_id, u.name AS actor_name, u.email AS actor_email, a.action,
                    a.entity_type, a.entity_id, a.before_data, a.after_data, a.metadata,
                    a.ip, a.user_agent, a.request_id, a.created_at
             FROM audit_logs AS a
             LEFT JOIN users AS u ON u.id = a.actor_id'
            . $where
            . ' ORDER BY a.created_at DESC, a.id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $name => $value) {
            $statement->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->bindValue('limit', $pagination->perPage, PDO::PARAM_INT);
        $statement->bindValue('offset', $pagination->offset(), PDO::PARAM_INT);
        $statement->execute();

        $entries = [];
        while (($row = $statement->fetch()) !== false) {
            $entries[] = $this->hydrate($row);
        }

        return $entries;
    }

    public function count(AuditLogFilter $filter): int
    {
        [$where, $params] = $this->predicates($filter);

        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM audit_logs AS a' . $where);
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    /** @return array{0: string, 1: array<string, int|string>} */
    private function predicates(AuditLogFilter $filter): array
    {
        $predicates = [];
        $params = [];

        if ($filter->actorId !== null) {
            $predicates[] = 'a.actor_id = :actor_id';
            $params['actor_id'] = $filter->actorId;
        }
        if ($filter->action !== null) {
            $predicates[] = 'a.action = :action';
            $params['action'] = $filter->action->value;
        }
        if ($filter->entityType !== null) {
            $predicates[] = 'a.entity_type = :entity_type';
            $params['entity_type'] = $filter->entityType;
        }
        if ($filter->from !== null) {
            $predicates[] = 'a.created_at >= :created_from';
            $params['created_from'] = Time::toDb($filter->from);
        }
        if ($filter->toExclusive !== null) {
            $predicates[] = 'a.created_at < :created_to';
            $params['created_to'] = Time::toDb($filter->toExclusive);
        }

        return [$predicates === [] ? '' : ' WHERE ' . implode(' AND ', $predicates), $params];
    }

    /** @param array<string, mixed>|null $data */
    private function encode(?array $data): ?string
    {
        return $data === null ? null : json_encode($data, self::JSON_FLAGS);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): AuditEntry
    {
        return new AuditEntry(
            id: (int) $row['id'],
            actorId: $row['actor_id'] === null ? null : (int) $row['actor_id'],
            actorName: $row['actor_name'],
            actorEmail: $row['actor_email'],
            action: AuditAction::from((string) $row['action']),
            entityType: (string) $row['entity_type'],
            entityId: $row['entity_id'] === null ? null : (int) $row['entity_id'],
            before: $this->decode($row['before_data']),
            after: $this->decode($row['after_data']),
            metadata: $this->decode($row['metadata']),
            ip: $row['ip'],
            userAgent: $row['user_agent'],
            requestId: $row['request_id'],
            createdAt: Time::fromDb($row['created_at']) ?? throw new \LogicException('audit_logs.created_at is NOT NULL.'),
        );
    }

    /** @return array<string, mixed>|null */
    private function decode(?string $json): ?array
    {
        if ($json === null) {
            return null;
        }

        /** @var array<string, mixed> $data */
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return $data;
    }
}
