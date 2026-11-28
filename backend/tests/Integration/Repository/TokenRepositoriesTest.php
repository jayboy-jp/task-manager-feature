<?php

declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Repository\PasswordResetTokenRepository;
use App\Repository\RefreshTokenRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDOException;
use Tests\Support\IntegrationTestCase;
use Tests\Support\UserFactory;

/** SQL shapes Q7a to Q7d of docs/queries.sql, plus the reset-token table. */
final class TokenRepositoriesTest extends IntegrationTestCase
{
    private RefreshTokenRepository $refresh;
    private PasswordResetTokenRepository $reset;
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->refresh = $this->container->get(RefreshTokenRepository::class);
        $this->reset = $this->container->get(PasswordResetTokenRepository::class);
        $this->userId = $this->container->get(UserFactory::class)->create()->id;
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    private function insertRefresh(string $hash, string $family = 'f1', string $expires = '2026-12-01 00:00:00'): int
    {
        return $this->refresh->insert($this->userId, $family, $hash, $this->at('2026-11-27 10:00:00'), $this->at($expires), $this->at('2026-12-27 10:00:00'));
    }

    public function testRefreshTokenRoundTrip(): void
    {
        $id = $this->insertRefresh(str_repeat('a', 64));

        $row = $this->refresh->findByHash(str_repeat('a', 64));

        self::assertNotNull($row);
        self::assertSame($id, $row->id);
        self::assertSame($this->userId, $row->userId);
        self::assertSame('f1', $row->familyId);
        self::assertSame('2026-11-27 10:00:00', $row->createdAt->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-01 00:00:00', $row->expiresAt->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-27 10:00:00', $row->familyExpiresAt->format('Y-m-d H:i:s'));
        self::assertNull($row->rotatedAt);
        self::assertNull($row->revokedAt);
        self::assertNull($this->refresh->findByHash(str_repeat('b', 64)));
    }

    public function testTheTokenHashIsUnique(): void
    {
        $this->insertRefresh(str_repeat('a', 64));

        $this->expectException(PDOException::class);
        $this->insertRefresh(str_repeat('a', 64), 'f2');
    }

    public function testMarkRotatedOnlyRecordsTheFirstRotation(): void
    {
        $id = $this->insertRefresh(str_repeat('a', 64));

        $this->refresh->markRotated($id, $this->at('2026-11-27 10:01:00'));
        $this->refresh->markRotated($id, $this->at('2026-11-27 10:09:00'));

        self::assertSame('2026-11-27 10:01:00', $this->refresh->findByHash(str_repeat('a', 64))?->rotatedAt?->format('Y-m-d H:i:s'));
    }

    public function testRevokeFamilyAffectsOnlyThatFamilyAndKeepsTheFirstRevocationTime(): void
    {
        $this->insertRefresh(str_repeat('a', 64), 'f1');
        $this->insertRefresh(str_repeat('b', 64), 'f1');
        $this->insertRefresh(str_repeat('c', 64), 'f2');

        $this->refresh->revokeFamily($this->userId, 'f1', $this->at('2026-11-27 10:05:00'));
        $this->refresh->revokeFamily($this->userId, 'f1', $this->at('2026-11-27 10:30:00'));

        self::assertSame('2026-11-27 10:05:00', $this->refresh->findByHash(str_repeat('a', 64))?->revokedAt?->format('Y-m-d H:i:s'));
        self::assertNotNull($this->refresh->findByHash(str_repeat('b', 64))?->revokedAt);
        self::assertNull($this->refresh->findByHash(str_repeat('c', 64))?->revokedAt);
    }

    public function testRevokeAllForUserLeavesOtherUsersAlone(): void
    {
        $other = $this->container->get(UserFactory::class)->create()->id;
        $this->insertRefresh(str_repeat('a', 64), 'f1');
        $this->refresh->insert(
            $other,
            'f9',
            str_repeat('d', 64),
            $this->at('2026-11-27 10:00:00'),
            $this->at('2026-12-01 00:00:00'),
            $this->at('2026-12-27 10:00:00'),
        );

        $this->refresh->revokeAllForUser($this->userId, $this->at('2026-11-27 11:00:00'));

        self::assertNotNull($this->refresh->findByHash(str_repeat('a', 64))?->revokedAt);
        self::assertNull($this->refresh->findByHash(str_repeat('d', 64))?->revokedAt);
    }

    public function testPurgeExpiredDeletesOnlyOlderRows(): void
    {
        $this->insertRefresh(str_repeat('a', 64), 'f1', '2026-11-20 00:00:00');
        $this->insertRefresh(str_repeat('b', 64), 'f2', '2026-11-26 12:00:00');

        self::assertSame(1, $this->refresh->purgeExpired($this->at('2026-11-26 10:00:00')));
        self::assertNull($this->refresh->findByHash(str_repeat('a', 64)));
        self::assertNotNull($this->refresh->findByHash(str_repeat('b', 64)));
    }

    public function testDeletingTheUserCascadesToItsTokens(): void
    {
        $this->insertRefresh(str_repeat('a', 64));
        $this->reset->insert($this->userId, str_repeat('e', 64), $this->at('2026-11-27 10:00:00'), $this->at('2026-11-27 11:00:00'));

        $this->pdo->exec('DELETE FROM users');

        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM refresh_tokens'));
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM password_reset_tokens'));
    }

    public function testAResetTokenIsFoundOnlyWhileUnusedAndUnexpired(): void
    {
        $hash = str_repeat('1', 64);
        $this->reset->insert($this->userId, $hash, $this->at('2026-11-27 10:00:00'), $this->at('2026-11-27 11:00:00'));

        self::assertSame($this->userId, $this->reset->findValidByHash($hash, $this->at('2026-11-27 10:59:59'))?->userId);
        self::assertNull($this->reset->findValidByHash($hash, $this->at('2026-11-27 11:00:00')), 'expires_at itself is already expired');
        self::assertNull($this->reset->findValidByHash(str_repeat('2', 64), $this->at('2026-11-27 10:30:00')));
    }

    public function testMarkUsedSucceedsExactlyOnce(): void
    {
        $hash = str_repeat('1', 64);
        $this->reset->insert($this->userId, $hash, $this->at('2026-11-27 10:00:00'), $this->at('2026-11-27 11:00:00'));
        $row = $this->reset->findValidByHash($hash, $this->at('2026-11-27 10:10:00'));
        self::assertNotNull($row);

        self::assertTrue($this->reset->markUsed($row->id, $this->at('2026-11-27 10:10:00')));
        self::assertFalse($this->reset->markUsed($row->id, $this->at('2026-11-27 10:11:00')));
        self::assertNull($this->reset->findValidByHash($hash, $this->at('2026-11-27 10:12:00')));
    }

    public function testInvalidateOpenForUserRetiresEveryUnusedToken(): void
    {
        $this->reset->insert($this->userId, str_repeat('1', 64), $this->at('2026-11-27 10:00:00'), $this->at('2026-11-27 11:00:00'));
        $this->reset->insert($this->userId, str_repeat('2', 64), $this->at('2026-11-27 10:01:00'), $this->at('2026-11-27 11:01:00'));

        $this->reset->invalidateOpenForUser($this->userId, $this->at('2026-11-27 10:02:00'));

        self::assertNull($this->reset->findValidByHash(str_repeat('1', 64), $this->at('2026-11-27 10:03:00')));
        self::assertNull($this->reset->findValidByHash(str_repeat('2', 64), $this->at('2026-11-27 10:03:00')));
    }

    public function testResetPurgeRemovesExpiredAndOldUsedTokens(): void
    {
        $this->reset->insert($this->userId, str_repeat('1', 64), $this->at('2026-11-20 10:00:00'), $this->at('2026-11-20 11:00:00'));
        $this->reset->insert($this->userId, str_repeat('2', 64), $this->at('2026-11-27 09:00:00'), $this->at('2026-11-27 12:00:00'));
        $this->reset->insert($this->userId, str_repeat('3', 64), $this->at('2026-11-27 09:00:00'), $this->at('2026-11-27 12:00:00'));
        $used = $this->reset->findValidByHash(str_repeat('3', 64), $this->at('2026-11-27 09:30:00'));
        self::assertNotNull($used);
        $this->reset->markUsed($used->id, $this->at('2026-11-26 09:30:00'));

        self::assertSame(2, $this->reset->purgeExpired($this->at('2026-11-27 00:00:00')));
        self::assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM password_reset_tokens'));
    }
}
