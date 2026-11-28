<?php

declare(strict_types=1);

namespace App\Security;

use App\Config\RefreshSettings;
use App\Database\Transactor;
use App\Domain\AuditAction;
use App\Domain\User;
use App\Exception\UnauthorizedException;
use App\Repository\RefreshTokenRepository;
use App\Repository\RefreshTokenRow;
use App\Repository\UserRepository;
use App\Service\AuditLogger;
use App\Support\TokenGenerator;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * Opaque, rotating refresh tokens (docs/architecture.md section 6.3).
 *
 * A login creates a family. Every refresh retires the presented token and issues a successor in the same
 * family, so a stolen token stops working as soon as the legitimate client refreshes. Presenting a token that
 * was already retired is either a harmless duplicate (two tabs, a retried request: tolerated for a few
 * seconds) or theft, in which case the whole family is revoked and both parties are signed out.
 * The family also carries an absolute expiry, so a session cannot be kept alive forever by refreshing.
 *
 * startSession, revoke and revokeAllForUser take part in the caller's transaction. rotate opens its own, and
 * the revocations that precede a refusal are committed BEFORE the exception is thrown: a rollback must not
 * undo the very defence the refusal is about.
 */
final class RefreshTokenService
{
    /** Retired tokens, and expired ones, are kept this long before tokens:purge may delete them. */
    private const PURGE_GRACE = '-1 day';

    public function __construct(
        private readonly RefreshTokenRepository $tokens,
        private readonly UserRepository $users,
        private readonly AuditLogger $audit,
        private readonly Transactor $transactor,
        private readonly TokenGenerator $generator,
        private readonly RefreshSettings $settings,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Starts a new family (a new login session) for the user. */
    public function startSession(User $user): IssuedRefreshToken
    {
        $now = $this->clock->now();

        return $this->issue($user->id, $this->generator->familyId(), $now, $this->after($now, $this->settings->absoluteTtlSeconds));
    }

    /**
     * Exchanges a refresh token for its successor.
     *
     * @throws UnauthorizedException token_invalid (unknown, revoked, reused, owner gone or deactivated) or token_expired
     */
    public function rotate(string $presented): RotatedRefreshToken
    {
        $now = $this->clock->now();
        $row = $this->tokens->findByHash($this->generator->hash($presented));
        if ($row === null || $row->revokedAt !== null) {
            throw $this->invalid();
        }

        $user = $this->users->find($row->userId);
        $sessionIsDead = $user === null
            || !$user->isActive
            // The user signed out everywhere (or changed the password) after this token was issued.
            || ($user->tokensValidAfter !== null && $user->tokensValidAfter > $row->createdAt);
        if ($sessionIsDead) {
            $this->tokens->revokeFamily($row->userId, $row->familyId, $now);
            throw $this->invalid();
        }

        if ($row->rotatedAt !== null && $now->getTimestamp() - $row->rotatedAt->getTimestamp() > $this->settings->reuseLeewaySeconds) {
            $this->revokeAfterReuse($row, $now);
            throw $this->invalid();
        }

        if ($row->expiresAt <= $now || $row->familyExpiresAt <= $now) {
            throw new UnauthorizedException('token_expired', 'Session has expired. Please sign in again.');
        }

        return $this->transactor->run(function () use ($row, $now): RotatedRefreshToken {
            // A duplicate presentation inside the leeway keeps the original rotated_at (markRotated is a no-op then).
            $this->tokens->markRotated($row->id, $now);

            return new RotatedRefreshToken($row->userId, $this->issue($row->userId, $row->familyId, $now, $row->familyExpiresAt));
        });
    }

    /** Ends the session (the whole family) of one presented token. Unknown tokens are ignored: logout is idempotent. */
    public function revoke(string $presented): void
    {
        $row = $this->tokens->findByHash($this->generator->hash($presented));
        if ($row !== null) {
            $this->tokens->revokeFamily($row->userId, $row->familyId, $this->clock->now());
        }
    }

    public function revokeAllForUser(int $userId): void
    {
        $this->tokens->revokeAllForUser($userId, $this->clock->now());
    }

    /** @return int rows deleted (tokens that expired more than a day ago) */
    public function purgeExpired(): int
    {
        return $this->tokens->purgeExpired($this->clock->now()->modify(self::PURGE_GRACE));
    }

    private function issue(int $userId, string $familyId, DateTimeImmutable $now, DateTimeImmutable $familyExpiresAt): IssuedRefreshToken
    {
        $plain = $this->generator->token();
        // The sliding window never outlives the absolute cap of the session.
        $expiresAt = min($this->after($now, $this->settings->ttlSeconds), $familyExpiresAt);
        $this->tokens->insert($userId, $familyId, $this->generator->hash($plain), $now, $expiresAt, $familyExpiresAt);

        return new IssuedRefreshToken($plain, $expiresAt);
    }

    private function revokeAfterReuse(RefreshTokenRow $row, DateTimeImmutable $now): void
    {
        $this->transactor->run(function () use ($row, $now): void {
            $this->tokens->revokeFamily($row->userId, $row->familyId, $now);
            $this->audit->record(
                AuditAction::RefreshReuseDetected,
                null,
                'user',
                $row->userId,
                metadata: ['family_id' => $row->familyId],
            );
        });
    }

    private function after(DateTimeImmutable $from, int $seconds): DateTimeImmutable
    {
        return $from->modify(sprintf('+%d seconds', $seconds));
    }

    private function invalid(): UnauthorizedException
    {
        return new UnauthorizedException('token_invalid', 'Session is invalid. Please sign in again.');
    }
}
