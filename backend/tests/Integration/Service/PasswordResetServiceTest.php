<?php

declare(strict_types=1);

namespace Tests\Integration\Service;

use App\Exception\BadRequestException;
use App\Exception\TooManyRequestsException;
use App\Repository\UserRepository;
use App\Security\PasswordHasher;
use App\Security\RefreshTokenService;
use App\Service\PasswordResetService;
use RuntimeException;
use Tests\Support\AuthTestCase;
use Tests\Support\UserFactory;

/** The reset flow with a recording mailer (docs/architecture.md section 6.6). */
final class PasswordResetServiceTest extends AuthTestCase
{
    private PasswordResetService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = $this->container->get(PasswordResetService::class);
    }

    private function assertInvalidToken(string $token): void
    {
        try {
            $this->service->reset($token, 'Brand-new-pass1');
            self::fail('Expected BadRequestException.');
        } catch (BadRequestException $e) {
            self::assertSame('invalid_reset_token', $e->errorCode());
        }
    }

    public function testARequestStoresOnlyTheHashAndMailsTheLinkAfterTheResponse(): void
    {
        $user = $this->users()->create('jane@example.com', name: 'Jane');

        $this->service->request('jane@example.com');

        self::assertSame([], $this->mailer->sent, 'nothing is sent before the response has gone out');
        $this->sendDeferredWork();
        self::assertCount(1, $this->mailer->sent);
        $message = $this->mailer->sent[0];
        self::assertSame('jane@example.com', $message->to);
        $token = $this->mailer->lastResetToken();
        self::assertStringContainsString('http://localhost:8080/reset-password?token=' . $token, $message->htmlBody);
        self::assertStringContainsString('60 minutes', $message->textBody);

        $row = $this->row('SELECT user_id, token_hash, expires_at, used_at FROM password_reset_tokens');
        self::assertIsArray($row);
        self::assertSame($user->id, (int) $row['user_id']);
        self::assertSame(hash('sha256', $token), $row['token_hash']);
        self::assertSame('2026-11-27 11:00:00', $row['expires_at']);
        self::assertNull($row['used_at']);
        self::assertSame(0, (int) $this->scalar("SELECT COUNT(*) FROM password_reset_tokens WHERE token_hash = '{$token}'"), 'the plain token is never stored');
    }

    public function testNothingHappensForAnUnknownOrDeactivatedAccount(): void
    {
        $this->users()->create('gone@example.com', active: false);

        $this->service->request('nobody@example.com');
        $this->service->request('gone@example.com');
        $this->sendDeferredWork();

        self::assertSame([], $this->mailer->sent);
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM password_reset_tokens'));
    }

    public function testAskingAgainRetiresTheEarlierLink(): void
    {
        $this->users()->create('jane@example.com');
        $this->service->request('jane@example.com');
        $this->sendDeferredWork();
        $first = $this->mailer->lastResetToken();
        $this->service->request('jane@example.com');
        $this->sendDeferredWork();
        $second = $this->mailer->lastResetToken();

        self::assertNotSame($first, $second);
        $this->assertInvalidToken($first);
        $this->service->reset($second, 'Brand-new-pass1');
    }

    public function testAMailFailureNeverReachesTheCallerAndIsLogged(): void
    {
        $this->users()->create('jane@example.com');
        $this->mailer->failWith = new RuntimeException('smtp down');

        $this->service->request('jane@example.com');
        $this->sendDeferredWork();

        self::assertTrue($this->logs->hasErrorThatContains('after_response.failed'));
    }

    public function testResetReplacesThePasswordConsumesTheTokenAndEndsEverySession(): void
    {
        $user = $this->users()->create('jane@example.com');
        $session = $this->container->get(RefreshTokenService::class)->startSession($user);
        $this->service->request('jane@example.com');
        $this->sendDeferredWork();
        $token = $this->mailer->lastResetToken();
        $this->clock->advance('+5 minutes');

        $this->service->reset($token, 'Brand-new-pass1');

        $updated = $this->container->get(UserRepository::class)->find($user->id);
        self::assertNotNull($updated);
        $hasher = $this->container->get(PasswordHasher::class);
        self::assertTrue($hasher->verify('Brand-new-pass1', $updated->passwordHash));
        self::assertFalse($hasher->verify(UserFactory::PASSWORD, $updated->passwordHash));
        self::assertSame('2026-11-27 10:05:00', $updated->tokensValidAfter?->format('Y-m-d H:i:s'));
        self::assertNotNull($this->scalar("SELECT used_at FROM password_reset_tokens WHERE user_id = {$user->id}"));
        self::assertNotNull($this->scalar('SELECT revoked_at FROM refresh_tokens'), $session->plain);
        $audit = $this->row("SELECT actor_id, entity_type, entity_id, metadata FROM audit_logs WHERE action = 'auth.password_reset'");
        self::assertIsArray($audit);
        self::assertNull($audit['actor_id']);
        self::assertSame('user', $audit['entity_type']);
        self::assertSame($user->id, (int) $audit['entity_id']);
        self::assertNull($audit['metadata']);
    }

    public function testATokenWorksOnlyOnce(): void
    {
        $this->users()->create('jane@example.com');
        $this->service->request('jane@example.com');
        $this->sendDeferredWork();
        $token = $this->mailer->lastResetToken();

        $this->service->reset($token, 'Brand-new-pass1');

        $this->assertInvalidToken($token);
    }

    public function testATokenExpiresAfterSixtyMinutes(): void
    {
        $this->users()->create('jane@example.com');
        $this->service->request('jane@example.com');
        $this->sendDeferredWork();
        $token = $this->mailer->lastResetToken();

        $this->clock->advance('+60 minutes');

        $this->assertInvalidToken($token);
    }

    public function testAnUnknownTokenIsInvalidAndChangesNothing(): void
    {
        $user = $this->users()->create('jane@example.com');

        $this->assertInvalidToken(str_repeat('f', 64));

        $unchanged = $this->container->get(UserRepository::class)->find($user->id);
        self::assertSame($user->passwordHash, $unchanged?->passwordHash);
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM audit_logs'));
    }

    public function testRequestsAreLimitedPerEmailAndPerAddressWhateverTheAccount(): void
    {
        $this->boot(['RATE_LIMIT_ENABLED' => 'true']);
        $service = $this->container->get(PasswordResetService::class);

        // 3 per e-mail: the fourth is refused even though the account does not exist.
        for ($i = 0; $i < 3; ++$i) {
            $service->request('nobody@example.com');
        }
        try {
            $service->request('nobody@example.com');
            self::fail('Expected TooManyRequestsException.');
        } catch (TooManyRequestsException $e) {
            self::assertSame('3600', $e->headers()['Retry-After']);
        }

        // 5 per address, and the refused request above was counted too: one more fits, the next does not.
        $service->request('a@example.com');
        $this->expectException(TooManyRequestsException::class);
        $service->request('b@example.com');
    }
}
