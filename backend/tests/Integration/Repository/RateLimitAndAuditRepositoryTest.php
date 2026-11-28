<?php

declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Domain\AuditAction;
use App\Http\Pagination;
use App\Repository\AuditEntryDraft;
use App\Repository\AuditLogFilter;
use App\Repository\AuditLogRepository;
use App\Repository\RateLimitRepository;
use DateTimeImmutable;
use DateTimeZone;
use Tests\Support\IntegrationTestCase;
use Tests\Support\UserFactory;

final class RateLimitAndAuditRepositoryTest extends IntegrationTestCase
{
    public function testHitIncrementsAtomicallyAndClearRemovesTheWindow(): void
    {
        $limits = $this->container->get(RateLimitRepository::class);

        self::assertSame(1, $limits->hit('login_ip', str_repeat('a', 64), 1000));
        self::assertSame(2, $limits->hit('login_ip', str_repeat('a', 64), 1000));
        self::assertSame(1, $limits->hit('login_ip', str_repeat('a', 64), 1900), 'a new window is a new counter');
        self::assertSame(1, $limits->hit('global', str_repeat('a', 64), 1000), 'a new bucket is a new counter');

        $limits->clear('login_ip', str_repeat('a', 64), 1000);

        self::assertSame(1, $limits->hit('login_ip', str_repeat('a', 64), 1000));
    }

    public function testPurgeDeletesWindowsOlderThanTheCutoff(): void
    {
        $limits = $this->container->get(RateLimitRepository::class);
        $limits->hit('login_ip', str_repeat('a', 64), 1000);
        $limits->hit('login_ip', str_repeat('b', 64), 5000);

        self::assertSame(1, $limits->purge(2000));
        self::assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM rate_limits'));
    }

    public function testAnAuditEntryIsStoredWithJsonAndClippedRequestMetadata(): void
    {
        $audit = $this->container->get(AuditLogRepository::class);
        $actor = $this->container->get(UserFactory::class)->create();

        $audit->insert(new AuditEntryDraft(
            action: AuditAction::UserRoleChanged,
            actorId: $actor->id,
            entityType: 'user',
            entityId: 7,
            before: ['role' => 'user'],
            after: ['role' => 'admin'],
            metadata: ['note' => 'Zoë / unicode'],
            ip: '203.0.113.9',
            userAgent: str_repeat('x', 400),
            requestId: 'req-1',
        ));

        $entries = $audit->search(new AuditLogFilter(), new Pagination(1, 10));
        self::assertCount(1, $entries);
        $entry = $entries[0];
        self::assertSame($actor->id, $entry->actorId);
        self::assertSame('Test User', $entry->actorName);
        self::assertSame(AuditAction::UserRoleChanged, $entry->action);
        self::assertSame(['role' => 'user'], $entry->before);
        self::assertSame(['role' => 'admin'], $entry->after);
        self::assertSame(['note' => 'Zoë / unicode'], $entry->metadata);
        self::assertSame(255, strlen((string) $entry->userAgent));
        self::assertSame('req-1', $entry->requestId);
    }

    public function testSearchFiltersByActionActorAndDateRangeNewestFirst(): void
    {
        $audit = $this->container->get(AuditLogRepository::class);
        $actor = $this->container->get(UserFactory::class)->create();
        $audit->insert(new AuditEntryDraft(AuditAction::PasswordReset, null, 'user', 1));
        $audit->insert(new AuditEntryDraft(AuditAction::LoginLockout, null, 'auth', null, metadata: ['email' => 'a@example.com']));
        $audit->insert(new AuditEntryDraft(AuditAction::UserRenamed, $actor->id, 'user', 2));
        $this->pdo->exec("UPDATE audit_logs SET created_at = '2026-11-01 10:00:00' WHERE action = 'auth.password_reset'");

        $all = $audit->search(new AuditLogFilter(), new Pagination(1, 10));
        self::assertSame(3, $audit->count(new AuditLogFilter()));
        self::assertSame(AuditAction::PasswordReset, $all[2]->action, 'the oldest entry is last');
        self::assertCount(1, $audit->search(new AuditLogFilter(action: AuditAction::LoginLockout), new Pagination(1, 10)));
        self::assertSame(1, $audit->count(new AuditLogFilter(actorId: $actor->id)));
        self::assertSame(1, $audit->count(new AuditLogFilter(entityType: 'auth')));
        $november = new DateTimeImmutable('2026-11-01', new DateTimeZone('UTC'));
        self::assertSame(1, $audit->count(new AuditLogFilter(from: $november, toExclusive: $november->modify('+1 day'))));
        self::assertSame(2, $audit->count(new AuditLogFilter(from: $november->modify('+1 day'))));
    }

    public function testTheActorLinkIsKeptAsNullWhenTheActorIsDeleted(): void
    {
        $audit = $this->container->get(AuditLogRepository::class);
        $actor = $this->container->get(UserFactory::class)->create();
        $audit->insert(new AuditEntryDraft(AuditAction::UserRenamed, $actor->id, 'user', 2));

        $this->pdo->exec('DELETE FROM users');

        $entry = $audit->search(new AuditLogFilter(), new Pagination(1, 10))[0];
        self::assertNull($entry->actorId);
        self::assertNull($entry->actorName);
    }
}
