<?php

declare(strict_types=1);

namespace App\Repository;

use App\Support\Time;
use DateTimeImmutable;
use PDO;

/** SQL for password_reset_tokens. Only the SHA-256 of a token is ever stored or looked up. */
final class PasswordResetTokenRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function insert(int $userId, string $tokenHash, DateTimeImmutable $createdAt, DateTimeImmutable $expiresAt): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO password_reset_tokens (user_id, token_hash, created_at, expires_at)
             VALUES (:user_id, :token_hash, :created_at, :expires_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'token_hash' => $tokenHash,
            'created_at' => Time::toDb($createdAt),
            'expires_at' => Time::toDb($expiresAt),
        ]);
    }

    /** Null for an unknown, already used or expired token: the three cases are deliberately not told apart. */
    public function findValidByHash(string $tokenHash, DateTimeImmutable $now): ?PasswordResetTokenRow
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, user_id FROM password_reset_tokens
             WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > :now'
        );
        $stmt->execute(['token_hash' => $tokenHash, 'now' => Time::toDb($now)]);
        $row = $stmt->fetch();

        return is_array($row) ? new PasswordResetTokenRow((int) $row['id'], (int) $row['user_id']) : null;
    }

    /**
     * Consumes a token. Returns false when somebody else consumed it first, which makes the single-use rule
     * hold even when two requests present the same token at the same moment.
     */
    public function markUsed(int $id, DateTimeImmutable $at): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE password_reset_tokens SET used_at = :at WHERE id = :id AND used_at IS NULL'
        );
        $stmt->execute(['at' => Time::toDb($at), 'id' => $id]);

        return $stmt->rowCount() === 1;
    }

    /** At most one live reset link per user: issuing a new one retires the earlier ones. */
    public function invalidateOpenForUser(int $userId, DateTimeImmutable $at): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE password_reset_tokens SET used_at = :at WHERE user_id = :user_id AND used_at IS NULL'
        );
        $stmt->execute(['at' => Time::toDb($at), 'user_id' => $userId]);
    }

    /** Deletes tokens that expired, or were used or superseded, before the cutoff. */
    public function purgeExpired(DateTimeImmutable $cutoff): int
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM password_reset_tokens
             WHERE expires_at < :cutoff_expired OR (used_at IS NOT NULL AND used_at < :cutoff_used)'
        );
        $stmt->execute(['cutoff_expired' => Time::toDb($cutoff), 'cutoff_used' => Time::toDb($cutoff)]);

        return $stmt->rowCount();
    }
}
