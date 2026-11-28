<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApiTestCase;

/** GET /api/admin/audit-logs: shape, ordering, filters and pagination. */
final class AuditLogTest extends ApiTestCase
{
    /** @param array<string, scalar|null> $values */
    private function insertAudit(?User $actor, string $action, string $createdAt, array $values = []): int
    {
        $row = $values + [
            'actor_id' => $actor?->id,
            'action' => $action,
            'entity_type' => str_starts_with($action, 'task.') ? 'task' : 'user',
            'entity_id' => 7,
            'created_at' => $createdAt,
        ];
        $columns = array_keys($row);
        $this->pdo->prepare('INSERT INTO audit_logs (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($row);

        return (int) $this->pdo->lastInsertId();
    }

    public function testAnEntryHasTheDocumentedShape(): void
    {
        $admin = $this->admin('Root');
        $id = $this->insertAudit($admin, 'user.role_changed', '2026-11-27 10:15:30', [
            'before_data' => '{"role": "user"}',
            'after_data' => '{"role": "admin"}',
            'ip' => '172.19.0.1',
            'user_agent' => 'Mozilla/5.0',
            'request_id' => '5f3a9c1e7b2d4a62',
        ]);

        $body = $this->json($this->api('GET', '/api/admin/audit-logs', $admin));

        self::assertSame([[
            'id' => $id,
            'action' => 'user.role_changed',
            'entity_type' => 'user',
            'entity_id' => 7,
            'actor' => ['id' => $admin->id, 'name' => 'Root', 'email' => $admin->email],
            'before' => ['role' => 'user'],
            'after' => ['role' => 'admin'],
            'metadata' => null,
            'ip' => '172.19.0.1',
            'user_agent' => 'Mozilla/5.0',
            'request_id' => '5f3a9c1e7b2d4a62',
            'created_at' => '2026-11-27T10:15:30Z',
        ]], $body['data']);
        self::assertSame(['page' => 1, 'per_page' => 20, 'total' => 1, 'total_pages' => 1], $body['meta']);
    }

    public function testSystemEventsHaveNoActorAndKeepTheirMetadata(): void
    {
        $this->insertAudit(null, 'auth.login_lockout', '2026-11-27 09:00:00', [
            'entity_type' => 'auth', 'metadata' => '{"email": "a@example.test", "attempts": 6, "window_seconds": 900}',
        ]);

        $entry = $this->json($this->api('GET', '/api/admin/audit-logs', $this->admin()))['data'][0];

        self::assertNull($entry['actor']);
        self::assertSame(['email' => 'a@example.test', 'attempts' => 6, 'window_seconds' => 900], $entry['metadata']);
    }

    public function testNewestFirstWithTheIdAsTieBreak(): void
    {
        $admin = $this->admin();
        $old = $this->insertAudit($admin, 'user.renamed', '2026-11-01 10:00:00');
        $tieA = $this->insertAudit($admin, 'user.renamed', '2026-11-02 10:00:00');
        $tieB = $this->insertAudit($admin, 'user.renamed', '2026-11-02 10:00:00');

        self::assertSame([$tieB, $tieA, $old], $this->ids($this->api('GET', '/api/admin/audit-logs', $admin)));
    }

    public function testFilters(): void
    {
        $admin = $this->admin();
        $other = $this->admin();
        $role = $this->insertAudit($admin, 'user.role_changed', '2026-11-10 10:00:00');
        $deleted = $this->insertAudit($other, 'task.deleted', '2026-11-12 23:59:59');
        $renamed = $this->insertAudit($other, 'user.renamed', '2026-11-13 00:00:00');
        $lockout = $this->insertAudit(null, 'auth.login_lockout', '2026-11-20 08:00:00', ['entity_type' => 'auth']);

        $ids = fn (string $q): array => $this->ids($this->api('GET', '/api/admin/audit-logs?' . $q, $admin));

        self::assertSame([$renamed, $deleted], $ids("actor_id={$other->id}"));
        self::assertSame([$role], $ids('action=user.role_changed'));
        self::assertSame([$lockout], $ids('entity_type=auth'));
        self::assertSame([$deleted], $ids('entity_type=task'));
        self::assertSame([$renamed], $ids("actor_id={$other->id}&entity_type=user"));
    }

    public function testDateRangeSemantics(): void
    {
        $admin = $this->admin();
        $nov12 = $this->insertAudit($admin, 'user.renamed', '2026-11-12 23:59:59');
        $nov13 = $this->insertAudit($admin, 'user.renamed', '2026-11-13 00:00:00');
        $nov14 = $this->insertAudit($admin, 'user.renamed', '2026-11-14 12:00:00');

        $ids = fn (string $q): array => $this->ids($this->api('GET', '/api/admin/audit-logs?' . $q, $admin));

        // A date means the whole day, `to` included.
        self::assertSame([$nov13], $ids('from=2026-11-13&to=2026-11-13'));
        self::assertSame([$nov14, $nov13], $ids('from=2026-11-13'));
        self::assertSame([$nov13, $nov12], $ids('to=2026-11-13'));
        // A date-time is inclusive on both ends and read as UTC.
        self::assertSame([$nov13], $ids('from=2026-11-13T00:00:00Z&to=2026-11-13T00:00:00Z'));
        self::assertSame([$nov14], $ids('from=' . rawurlencode('2026-11-14T13:00:00+01:00') . '&to=2026-11-14T12:00:00Z'));
    }

    public function testPagination(): void
    {
        $admin = $this->admin();
        for ($i = 1; $i <= 5; ++$i) {
            $this->insertAudit($admin, 'user.renamed', "2026-11-0$i 10:00:00");
        }

        $second = $this->json($this->api('GET', '/api/admin/audit-logs?per_page=2&page=2', $admin));
        $beyond = $this->json($this->api('GET', '/api/admin/audit-logs?per_page=2&page=9', $admin));

        self::assertCount(2, $second['data']);
        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 5, 'total_pages' => 3], $second['meta']);
        self::assertSame([], $beyond['data']);
        self::assertSame(5, $beyond['meta']['total']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidQueries(): iterable
    {
        yield 'bad action' => ['action=user.exploded', 'action'];
        yield 'bad entity type' => ['entity_type=planet', 'entity_type'];
        yield 'bad actor' => ['actor_id=abc', 'actor_id'];
        yield 'bad from' => ['from=yesterday', 'from'];
        yield 'impossible date' => ['from=2026-02-31', 'from'];
        yield 'bad to' => ['to=2026-13-01', 'to'];
        yield 'to before from' => ['from=2026-11-10&to=2026-11-01', 'to'];
        yield 'per_page too large' => ['per_page=101', 'per_page'];
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidQueriesAre400(string $query, string $field): void
    {
        $this->assertError($this->api('GET', '/api/admin/audit-logs?' . $query, $this->admin()), 400, 'invalid_query', [$field]);
    }

    public function testTheLogIsReadOnly(): void
    {
        $admin = $this->admin();

        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $this->assertError($this->api($method, '/api/admin/audit-logs', $admin, []), 405, 'method_not_allowed');
        }
    }
}
