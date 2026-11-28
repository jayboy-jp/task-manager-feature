<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Psr\Http\Message\ResponseInterface;
use Tests\Support\AuthTestCase;
use Tests\Support\UserFactory;

final class PasswordChangeTest extends AuthTestCase
{
    private const NEW = 'A-better-passw0rd';

    /**
     * @param array<array-key, mixed> $body
     */
    private function change(string $accessToken, array $body): ResponseInterface
    {
        return $this->send('PUT', '/api/auth/password', $this->bearer($accessToken), $body);
    }

    public function testItChangesThePasswordAndKeepsTheCallerSignedInWhileEndingOtherSessions(): void
    {
        $user = $this->users()->create('jane@example.com');
        $phone = $this->signIn($user);
        $laptop = $this->signIn($user);
        $this->clock->advance('+1 second');

        $response = $this->change($phone['access'], ['current_password' => UserFactory::PASSWORD, 'new_password' => self::NEW]);

        self::assertSame(200, $response->getStatusCode());
        // A fresh session for the caller.
        $newAccess = $this->accessToken($response);
        $newRefresh = $this->refreshCookie($response);
        self::assertSame(200, $this->request('GET', '/api/auth/me', $this->bearer($newAccess))->getStatusCode());
        self::assertSame(200, $this->refresh($newRefresh)->getStatusCode());
        // Every other session is gone: old access tokens (including the caller's old one) and all older refresh tokens.
        foreach ([$phone, $laptop] as $old) {
            $this->assertError($this->request('GET', '/api/auth/me', $this->bearer($old['access'])), 401, 'token_invalid');
            $this->assertError($this->refresh($old['refresh']), 401, 'token_invalid');
        }
        // The new password works, the old one does not.
        self::assertSame(200, $this->login('jane@example.com', self::NEW)->getStatusCode());
        $this->assertError($this->login('jane@example.com', UserFactory::PASSWORD), 401, 'invalid_credentials');
    }

    public function testAWrongCurrentPasswordIs422OnThatFieldAndChangesNothing(): void
    {
        $user = $this->users()->create('jane@example.com');
        $session = $this->signIn($user);
        $before = $this->scalar("SELECT password_hash FROM users WHERE id = {$user->id}");

        $response = $this->change($session['access'], ['current_password' => 'Wrong-password-1', 'new_password' => self::NEW]);

        $this->assertError($response, 422, 'validation_failed', ['current_password']);
        self::assertSame($before, $this->scalar("SELECT password_hash FROM users WHERE id = {$user->id}"));
        self::assertSame(200, $this->refresh($session['refresh'])->getStatusCode(), 'sessions are untouched');
    }

    public function testTheNewPasswordMustDifferAndFollowThePolicy(): void
    {
        $session = $this->signIn($this->users()->create());

        foreach ([UserFactory::PASSWORD, 'short1', 'NoDigitsInHereAtAll'] as $new) {
            $response = $this->change($session['access'], ['current_password' => UserFactory::PASSWORD, 'new_password' => $new]);
            $this->assertError($response, 422, 'validation_failed', ['new_password']);
        }
        $this->assertError($this->change($session['access'], []), 422, 'validation_failed', ['current_password', 'new_password']);
    }

    public function testItNeedsAnAccessToken(): void
    {
        $this->assertError($this->send('PUT', '/api/auth/password', [], ['current_password' => 'a', 'new_password' => self::NEW]), 401, 'token_missing');
    }

    public function testAttemptsAreLimitedPerUser(): void
    {
        $this->boot(['RATE_LIMIT_ENABLED' => 'true']);
        $session = $this->signIn($this->users()->create());

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $wrong = $this->change($session['access'], ['current_password' => 'Wrong-password-1', 'new_password' => self::NEW]);
            $this->assertError($wrong, 422, 'validation_failed');
        }
        $limited = $this->change($session['access'], ['current_password' => 'Wrong-password-1', 'new_password' => self::NEW]);

        $this->assertError($limited, 429, 'too_many_requests');
        self::assertSame('900', $limited->getHeaderLine('Retry-After'));
    }
}
