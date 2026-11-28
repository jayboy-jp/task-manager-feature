<?php

declare(strict_types=1);

namespace App\Repository;

use App\Support\Time;
use DateTimeImmutable;
use PDO;

/**
 * SQL for refresh_tokens (queries Q7a to Q7d of docs/queries.sql). Every timestamp comes from the caller's
 * clock so PHP and MySQL never disagree about "now". Transactions are the service's business.
 */
final class RefreshTokenRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function insert(
        int $userId,
        string $familyId,
        string $tokenHash,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $expiresAt,
        DateTimeImmutable $familyExpiresAt,
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO refresh_tokens (user_id, family_id, token_hash, created_at, expires_at, family_expires_at)
             VALUES (:user_id, :family_id, :token_hash, :created_at, :expires_at, :family_expires_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'family_id' => $familyId,
            'token_hash' => $tokenHash,
            'created_at' => Time::toDb($createdAt),
            'expires_at' => Time::toDb($expiresAt),
            'family_expires_at' => Time::toDb($familyExpiresAt),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** Q7a: a single-row lookup through the unique index on the hash. */
    public function findByHash(string $tokenHash): ?RefreshTokenRow
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, user_id, family_id, created_at, expires_at, family_expires_at, rotated_at, revoked_at
             FROM refresh_tokens
             WHERE token_hash = :token_hash'
        );
        $stmt->execute(['token_hash' => $tokenHash]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }

        return new RefreshTokenRow(
            id: (int) $row['id'],
            userId: (int) $row['user_id'],
            familyId: (string) $row['family_id'],
            createdAt: Time::fromDb((string) $row['created_at']) ?? throw new \UnexpectedValueException('created_at'),
            expiresAt: Time::fromDb((string) $row['expires_at']) ?? throw new \UnexpectedValueException('expires_at'),
            familyExpiresAt: Time::fromDb((string) $row['family_expires_at'])
                ?? throw new \UnexpectedValueException('family_expires_at'),
            rotatedAt: Time::fromDb($row['rotated_at'] === null ? null : (string) $row['rotated_at']),
            revokedAt: Time::fromDb($row['revoked_at'] === null ? null : (string) $row['revoked_at']),
        );
    }

    /** Only the first rotation counts: a duplicate presentation must not move rotated_at forward. */
    public function markRotated(int $id, DateTimeImmutable $at): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE refresh_tokens SET rotated_at = :at WHERE id = :id AND rotated_at IS NULL'
        );
        $stmt->execute(['at' => Time::toDb($at), 'id' => $id]);
    }

    /** Q7b: revoke every still-live token of one login session (theft detected, or logout of one device). */
    public function revokeFamily(int $userId, string $familyId, DateTimeImmutable $at): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE refresh_tokens SET revoked_at = :at
             WHERE user_id = :user_id AND family_id = :family_id AND revoked_at IS NULL'
        );
        $stmt->execute(['at' => Time::toDb($at), 'user_id' => $userId, 'family_id' => $familyId]);
    }

    /** Q7c: logout-all, password change or reset, deactivation. */
    public function revokeAllForUser(int $userId, DateTimeImmutable $at): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE refresh_tokens SET revoked_at = :at WHERE user_id = :user_id AND revoked_at IS NULL'
        );
        $stmt->execute(['at' => Time::toDb($at), 'user_id' => $userId]);
    }

    /** Q7d: returns the number of deleted rows. */
    public function purgeExpired(DateTimeImmutable $cutoff): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM refresh_tokens WHERE expires_at < :cutoff');
        $stmt->execute(['cutoff' => Time::toDb($cutoff)]);

        return $stmt->rowCount();
    }
}
