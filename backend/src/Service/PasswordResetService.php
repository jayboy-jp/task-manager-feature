<?php

declare(strict_types=1);

namespace App\Service;

use App\Config\PasswordSettings;
use App\Database\Transactor;
use App\Domain\AuditAction;
use App\Exception\BadRequestException;
use App\Mail\Mailer;
use App\Mail\PasswordResetMail;
use App\Repository\PasswordResetTokenRepository;
use App\Repository\UserRepository;
use App\Security\PasswordHasher;
use App\Security\RateLimiter;
use App\Security\RateLimitPolicy;
use App\Security\RefreshTokenService;
use App\Support\AfterResponse;
use App\Support\RequestContext;
use App\Support\TokenGenerator;
use Psr\Clock\ClockInterface;

/**
 * Forgotten-password flow (docs/architecture.md section 6.6).
 *
 * request() returns the same way for every input, so the endpoint cannot be used to find out which e-mail
 * addresses have an account: the limits depend only on the input, and the e-mail is sent after the response.
 * The reset token is 256 random bits, only its SHA-256 is stored, and it appears nowhere except in the e-mail.
 */
final class PasswordResetService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordResetTokenRepository $resetTokens,
        private readonly RefreshTokenService $refreshTokens,
        private readonly PasswordHasher $hasher,
        private readonly RateLimiter $limiter,
        private readonly TokenGenerator $generator,
        private readonly PasswordResetMail $mailFactory,
        private readonly Mailer $mailer,
        private readonly AfterResponse $afterResponse,
        private readonly AuditLogger $audit,
        private readonly Transactor $transactor,
        private readonly RequestContext $context,
        private readonly PasswordSettings $settings,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @throws \App\Exception\TooManyRequestsException */
    public function request(string $email): void
    {
        $this->limiter->enforce(RateLimitPolicy::ForgotIp, 'ip:' . ($this->context->ip ?? 'unknown'));
        $this->limiter->enforce(RateLimitPolicy::ForgotEmail, 'email:' . $email);

        $user = $this->users->findByEmail($email);
        if ($user === null || !$user->isActive) {
            return;
        }

        $now = $this->clock->now();
        $token = $this->generator->token();
        $this->transactor->run(function () use ($user, $token, $now): void {
            // At most one live link per user: asking again retires the earlier one.
            $this->resetTokens->invalidateOpenForUser($user->id, $now);
            $this->resetTokens->insert(
                $user->id,
                $this->generator->hash($token),
                $now,
                $now->modify(sprintf('+%d seconds', $this->settings->resetTtlSeconds)),
            );
        });

        $message = $this->mailFactory->build($user->email, $user->name, $token);
        $this->afterResponse->defer(fn () => $this->mailer->send($message));
    }

    /**
     * The password is already validated against the policy by the controller.
     *
     * @throws BadRequestException invalid_reset_token (unknown, expired or already used: deliberately one answer)
     */
    public function reset(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $newPassword): void
    {
        $hash = $this->hasher->hash($newPassword);

        $this->transactor->run(function () use ($token, $hash): void {
            $now = $this->clock->now();
            $row = $this->resetTokens->findValidByHash($this->generator->hash($token), $now);
            // markUsed is the single-use gate: of two requests presenting the same token, only one wins.
            if ($row === null || !$this->resetTokens->markUsed($row->id, $now)) {
                throw new BadRequestException('invalid_reset_token', 'This reset link is invalid or has expired.');
            }

            $this->users->updatePasswordHash($row->userId, $hash);
            $this->users->setTokensValidAfter($row->userId, $now);
            $this->refreshTokens->revokeAllForUser($row->userId);
            $this->audit->record(AuditAction::PasswordReset, null, 'user', $row->userId);
        });
    }
}
