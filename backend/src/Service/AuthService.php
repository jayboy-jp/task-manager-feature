<?php

declare(strict_types=1);

namespace App\Service;

use App\Config\RateLimitSettings;
use App\Database\Transactor;
use App\Domain\AuditAction;
use App\Domain\Role;
use App\Domain\User;
use App\Exception\ConflictException;
use App\Exception\EmailTakenException;
use App\Exception\ForbiddenException;
use App\Exception\TooManyRequestsException;
use App\Exception\UnauthorizedException;
use App\Exception\ValidationException;
use App\Repository\UserRepository;
use App\Security\IssuedRefreshToken;
use App\Security\JwtService;
use App\Security\PasswordHasher;
use App\Security\RateLimiter;
use App\Security\RateLimitPolicy;
use App\Security\RefreshTokenService;
use App\Support\RequestContext;
use Psr\Clock\ClockInterface;

/**
 * Registration, sign-in, session lifecycle and password change (docs/architecture.md section 6.1).
 *
 * Inputs are already validated and normalised (trimmed, lower-cased e-mail) by the controller. Every method
 * that ends a session or changes the credentials also sets `tokens_valid_after`, which is what makes the
 * access tokens issued before that instant stop working (AuthMiddleware compares it with the token's `iat`).
 */
final class AuthService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
        private readonly JwtService $jwt,
        private readonly RefreshTokenService $refreshTokens,
        private readonly RateLimiter $limiter,
        private readonly RateLimitSettings $rateLimits,
        private readonly AuditLogger $audit,
        private readonly Transactor $transactor,
        private readonly RequestContext $context,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * The role is fixed to `user`: it is not a parameter on purpose, so nothing a client sends can reach it.
     *
     * @throws ConflictException email_taken
     */
    public function register(string $name, string $email, #[\SensitiveParameter] string $password): AuthSession
    {
        $hash = $this->hasher->hash($password);

        return $this->transactor->run(function () use ($name, $email, $hash): AuthSession {
            try {
                $user = $this->users->create($name, $email, $hash, Role::User);
            } catch (EmailTakenException) {
                throw new ConflictException('email_taken', 'An account with this e-mail already exists.', ['email' => ['This e-mail is already registered.']]);
            }

            return $this->issueSession($user);
        });
    }

    /**
     * The work is the same whether or not the account exists (rate limit hit, lookup, one password
     * verification), so neither the answer nor its timing reveals which e-mails are registered.
     *
     * @throws TooManyRequestsException
     * @throws UnauthorizedException invalid_credentials
     * @throws ForbiddenException account_disabled
     */
    public function login(string $email, #[\SensitiveParameter] string $password): AuthSession
    {
        $ip = 'ip:' . ($this->context->ip ?? 'unknown');
        $pair = $ip . '|email:' . $email;

        $this->limiter->enforce(RateLimitPolicy::LoginIp, $ip);
        // Counted BEFORE the password is checked: parallel guesses cannot all slip under the limit.
        $attempt = $this->limiter->hit(RateLimitPolicy::LoginIpEmail, $pair);
        if (!$attempt->allowed) {
            if ($attempt->hits === $attempt->limit + 1) {
                $this->recordLockout($email, $attempt->hits);
            }
            throw new TooManyRequestsException($attempt->retryAfter);
        }

        $user = $this->users->findByEmail($email);
        if ($user === null) {
            $this->hasher->dummyVerify($password);
            throw $this->invalidCredentials();
        }
        if (!$this->hasher->verify($password, $user->passwordHash)) {
            throw $this->invalidCredentials();
        }
        // Only someone who knows the password learns that the account is disabled, so this leaks nothing.
        if (!$user->isActive) {
            throw new ForbiddenException('This account has been deactivated. Contact an administrator.', 'account_disabled');
        }

        $this->limiter->clear(RateLimitPolicy::LoginIpEmail, $pair);

        return $this->transactor->run(function () use ($user, $password): AuthSession {
            // password_needs_rehash: raising the cost in the environment upgrades hashes at the next sign-in.
            if ($this->hasher->needsRehash($user->passwordHash)) {
                $this->users->updatePasswordHash($user->id, $this->hasher->hash($password));
            }
            $this->users->markLogin($user->id, $this->clock->now());

            return $this->issueSession($this->reload($user->id));
        });
    }

    /**
     * Rotates the refresh token and issues a new access token.
     *
     * @throws UnauthorizedException token_missing, token_invalid or token_expired
     */
    public function refresh(?string $presentedToken): AuthSession
    {
        if ($presentedToken === null || $presentedToken === '') {
            throw new UnauthorizedException('token_missing', 'Refresh token is missing.');
        }

        $rotated = $this->refreshTokens->rotate($presentedToken);
        $user = $this->users->find($rotated->userId) ?? throw new UnauthorizedException('token_invalid', 'Session is invalid. Please sign in again.');

        return $this->sessionFor($user, $rotated->token);
    }

    /** Ends this device's session. Idempotent and silent about unknown tokens. */
    public function logout(?string $presentedToken): void
    {
        if ($presentedToken !== null && $presentedToken !== '') {
            $this->refreshTokens->revoke($presentedToken);
        }
    }

    public function logoutAll(User $user): void
    {
        $this->transactor->run(fn () => $this->endAllSessions($user->id));
    }

    public function updateProfile(User $user, string $name): User
    {
        $this->users->updateName($user->id, $name);

        return $this->reload($user->id);
    }

    /**
     * Returns a new session for the caller: every OTHER session is revoked, this device stays signed in.
     *
     * @throws ValidationException current_password is wrong, or the new password equals it
     * @throws TooManyRequestsException
     */
    public function changePassword(User $user, #[\SensitiveParameter] string $current, #[\SensitiveParameter] string $new): AuthSession
    {
        $this->limiter->enforce(RateLimitPolicy::PasswordChangeUser, 'user:' . $user->id);

        if (!$this->hasher->verify($current, $user->passwordHash)) {
            throw new ValidationException(['current_password' => ['Current password is incorrect.']]);
        }
        if ($new === $current) {
            throw new ValidationException(['new_password' => ['New password must be different from the current one.']]);
        }

        $hash = $this->hasher->hash($new);

        return $this->transactor->run(function () use ($user, $hash): AuthSession {
            $this->users->updatePasswordHash($user->id, $hash);
            $this->endAllSessions($user->id);

            return $this->issueSession($this->reload($user->id));
        });
    }

    /** Invalidates every access token issued before now and every refresh token. Joins the caller's transaction. */
    private function endAllSessions(int $userId): void
    {
        $this->users->setTokensValidAfter($userId, $this->clock->now());
        $this->refreshTokens->revokeAllForUser($userId);
    }

    private function issueSession(User $user): AuthSession
    {
        return $this->sessionFor($user, $this->refreshTokens->startSession($user));
    }

    private function sessionFor(User $user, IssuedRefreshToken $refresh): AuthSession
    {
        $access = $this->jwt->issue($user);

        return new AuthSession($user, $access->token, $access->expiresIn, $refresh->plain, $refresh->expiresAt);
    }

    private function recordLockout(string $email, int $attempts): void
    {
        $target = $this->users->findByEmail($email);
        $this->audit->record(
            AuditAction::LoginLockout,
            null,
            'auth',
            $target?->id,
            metadata: ['email' => $email, 'attempts' => $attempts, 'window_seconds' => $this->rateLimits->limit(RateLimitPolicy::LoginIpEmail)['window']],
        );
    }

    private function reload(int $id): User
    {
        return $this->users->find($id) ?? throw new \LogicException('A user that was just written could not be read back.');
    }

    private function invalidCredentials(): UnauthorizedException
    {
        return new UnauthorizedException('invalid_credentials', 'Invalid e-mail or password.');
    }
}
