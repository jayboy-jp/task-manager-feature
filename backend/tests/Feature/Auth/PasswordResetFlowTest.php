<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Tests\Support\AuthTestCase;
use Tests\Support\UserFactory;

final class PasswordResetFlowTest extends AuthTestCase
{
    private const NEW = 'A-better-passw0rd';
    private const ACCEPTED = ['data' => ['message' => 'If an account exists for that address, a reset link has been sent.']];

    public function testForgotAnswersIdenticallyForKnownAndUnknownAddresses(): void
    {
        $this->users()->create('jane@example.com');

        $known = $this->post('/api/auth/forgot-password', ['email' => 'jane@example.com']);
        $unknown = $this->post('/api/auth/forgot-password', ['email' => 'nobody@example.com']);

        self::assertSame(202, $known->getStatusCode());
        self::assertSame(202, $unknown->getStatusCode());
        self::assertSame(self::ACCEPTED, $this->json($known));
        self::assertSame((string) $known->getBody(), (string) $unknown->getBody());
        self::assertSame($known->getHeaders()['Content-Type'], $unknown->getHeaders()['Content-Type']);
    }

    public function testTheLinkIsMailedAfterTheResponseAndNeverAppearsInIt(): void
    {
        $this->users()->create('jane@example.com');

        $response = $this->post('/api/auth/forgot-password', ['email' => 'Jane@Example.com']);
        self::assertSame([], $this->mailer->sent);
        $this->sendDeferredWork();

        self::assertCount(1, $this->mailer->sent);
        self::assertSame('jane@example.com', $this->mailer->sent[0]->to);
        $token = $this->mailer->lastResetToken();
        self::assertStringNotContainsString($token, (string) $response->getBody());
        self::assertStringNotContainsString($token, json_encode(array_map(static fn ($r) => $r->toArray(), $this->logs->getRecords()), JSON_THROW_ON_ERROR));
    }

    public function testNoMailGoesToUnknownOrDeactivatedAccounts(): void
    {
        $this->users()->create('gone@example.com', active: false);

        $this->post('/api/auth/forgot-password', ['email' => 'gone@example.com']);
        $this->post('/api/auth/forgot-password', ['email' => 'nobody@example.com']);
        $this->sendDeferredWork();

        self::assertSame([], $this->mailer->sent);
    }

    public function testForgotValidatesTheEmail(): void
    {
        $this->assertError($this->post('/api/auth/forgot-password', ['email' => 'nope']), 422, 'validation_failed', ['email']);
        $this->assertError($this->post('/api/auth/forgot-password', []), 422, 'validation_failed', ['email']);
    }

    public function testForgotIsLimitedPerEmailAndPerAddressWhetherOrNotTheAccountExists(): void
    {
        $this->boot(['RATE_LIMIT_ENABLED' => 'true']);
        $this->users()->create('jane@example.com');

        for ($i = 1; $i <= 3; ++$i) {
            self::assertSame(202, $this->post('/api/auth/forgot-password', ['email' => 'jane@example.com'])->getStatusCode());
            $unknown = $this->post('/api/auth/forgot-password', ['email' => 'nobody@example.com'], [], ['REMOTE_ADDR' => "198.51.100.{$i}"]);
            self::assertSame(202, $unknown->getStatusCode());
        }

        $knownLimited = $this->post('/api/auth/forgot-password', ['email' => 'jane@example.com'], [], ['REMOTE_ADDR' => '198.51.100.50']);
        $unknownLimited = $this->post('/api/auth/forgot-password', ['email' => 'nobody@example.com'], [], ['REMOTE_ADDR' => '198.51.100.51']);
        $this->assertError($knownLimited, 429, 'too_many_requests');
        $this->assertError($unknownLimited, 429, 'too_many_requests');
        self::assertSame('3600', $knownLimited->getHeaderLine('Retry-After'));
    }

    public function testTheWholeFlowFromEmailToANewSignIn(): void
    {
        $user = $this->users()->create('jane@example.com');
        $session = $this->signIn($user);
        $this->post('/api/auth/forgot-password', ['email' => 'jane@example.com']);
        $this->sendDeferredWork();
        $token = $this->mailer->lastResetToken();
        $this->clock->advance('+1 second');

        $response = $this->post('/api/auth/reset-password', ['token' => $token, 'new_password' => self::NEW]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['data' => ['message' => 'Your password has been reset. Please sign in.']], $this->json($response));
        self::assertSame('', $response->getHeaderLine('Set-Cookie'), 'no session is issued by a reset');
        // Existing sessions are dead.
        $this->assertError($this->refresh($session['refresh']), 401, 'token_invalid');
        $this->assertError($this->request('GET', '/api/auth/me', $this->bearer($session['access'])), 401, 'token_invalid');
        // The new password works, the old one does not.
        $this->assertError($this->login('jane@example.com', UserFactory::PASSWORD), 401, 'invalid_credentials');
        self::assertSame(200, $this->login('jane@example.com', self::NEW)->getStatusCode());
        self::assertSame(1, $this->countRows('audit_logs', "action = 'auth.password_reset' AND actor_id IS NULL AND entity_id = {$user->id}"));
    }

    public function testATokenWorksOnlyOnce(): void
    {
        $this->users()->create('jane@example.com');
        $this->post('/api/auth/forgot-password', ['email' => 'jane@example.com']);
        $this->sendDeferredWork();
        $token = $this->mailer->lastResetToken();

        self::assertSame(200, $this->post('/api/auth/reset-password', ['token' => $token, 'new_password' => self::NEW])->getStatusCode());

        $this->assertError($this->post('/api/auth/reset-password', ['token' => $token, 'new_password' => 'Another-passw0rd']), 400, 'invalid_reset_token');
    }

    public function testExpiredAndUnknownTokensGiveTheSameAnswer(): void
    {
        $this->users()->create('jane@example.com');
        $this->post('/api/auth/forgot-password', ['email' => 'jane@example.com']);
        $this->sendDeferredWork();
        $token = $this->mailer->lastResetToken();
        $this->clock->advance('+61 minutes');

        $expired = $this->post('/api/auth/reset-password', ['token' => $token, 'new_password' => self::NEW]);
        $unknown = $this->post('/api/auth/reset-password', ['token' => str_repeat('0', 64), 'new_password' => self::NEW]);

        $this->assertError($expired, 400, 'invalid_reset_token');
        $this->assertError($unknown, 400, 'invalid_reset_token');
        self::assertSame($this->json($expired)['error']['message'] ?? null, $this->json($unknown)['error']['message'] ?? null);
    }

    public function testAWeakPasswordIs422AndKeepsTheTokenUsable(): void
    {
        $this->users()->create('jane@example.com');
        $this->post('/api/auth/forgot-password', ['email' => 'jane@example.com']);
        $this->sendDeferredWork();
        $token = $this->mailer->lastResetToken();

        $this->assertError($this->post('/api/auth/reset-password', ['token' => $token, 'new_password' => 'weak']), 422, 'validation_failed', ['new_password']);
        $this->assertError($this->post('/api/auth/reset-password', ['token' => 'short', 'new_password' => self::NEW]), 422, 'validation_failed', ['token']);
        $this->assertError($this->post('/api/auth/reset-password', []), 422, 'validation_failed', ['token', 'new_password']);

        self::assertSame(200, $this->post('/api/auth/reset-password', ['token' => $token, 'new_password' => self::NEW])->getStatusCode());
    }
}
