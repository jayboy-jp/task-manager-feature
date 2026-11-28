<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Tests\Support\AuthTestCase;

final class LogoutTest extends AuthTestCase
{
    private const CLEARED = 'tm_refresh=; Max-Age=0; Path=/api/auth; HttpOnly; SameSite=Strict';

    public function testLogoutRevokesTheSessionAndClearsTheCookie(): void
    {
        $session = $this->signIn($this->users()->create());

        $response = $this->send('POST', '/api/auth/logout', self::CSRF, null, ['tm_refresh' => $session['refresh']]);

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
        self::assertSame(self::CLEARED, $response->getHeaderLine('Set-Cookie'));
        $this->assertError($this->refresh($session['refresh']), 401, 'token_invalid');
    }

    public function testItEndsOnlyThisDevicesSession(): void
    {
        $user = $this->users()->create();
        $phone = $this->signIn($user);
        $laptop = $this->signIn($user);

        $this->send('POST', '/api/auth/logout', self::CSRF, null, ['tm_refresh' => $phone['refresh']]);

        self::assertSame(200, $this->refresh($laptop['refresh'])->getStatusCode());
    }

    public function testTheAccessTokenAlreadyIssuedStaysValidUntilItExpires(): void
    {
        $session = $this->signIn($this->users()->create());
        $this->send('POST', '/api/auth/logout', self::CSRF, null, ['tm_refresh' => $session['refresh']]);

        self::assertSame(200, $this->request('GET', '/api/auth/me', $this->bearer($session['access']))->getStatusCode());
    }

    public function testItIsIdempotentForMissingAndUnknownCookies(): void
    {
        foreach ([[], ['tm_refresh' => str_repeat('a', 64)]] as $cookies) {
            $response = $this->send('POST', '/api/auth/logout', self::CSRF, null, $cookies);

            self::assertSame(204, $response->getStatusCode());
            self::assertSame(self::CLEARED, $response->getHeaderLine('Set-Cookie'));
        }
    }

    public function testItRequiresTheCsrfHeaderAndAnAcceptableOrigin(): void
    {
        $session = $this->signIn($this->users()->create());
        $cookies = ['tm_refresh' => $session['refresh']];

        $this->assertError($this->send('POST', '/api/auth/logout', [], null, $cookies), 403, 'csrf_failed');
        $this->assertError($this->send('POST', '/api/auth/logout', self::CSRF + ['Origin' => 'https://evil.example'], null, $cookies), 403, 'csrf_failed');
        self::assertSame(200, $this->refresh($session['refresh'])->getStatusCode(), 'the refused logouts did not revoke anything');
    }

    public function testLogoutAllEndsEverySessionAndEveryAccessToken(): void
    {
        $user = $this->users()->create();
        $other = $this->users()->create();
        $phone = $this->signIn($user);
        $laptop = $this->signIn($user);
        $bystander = $this->signIn($other);
        $this->clock->advance('+1 second');

        $response = $this->post('/api/auth/logout-all', [], $this->bearer($phone['access']));

        self::assertSame(204, $response->getStatusCode());
        self::assertSame(self::CLEARED, $response->getHeaderLine('Set-Cookie'));
        foreach ([$phone, $laptop] as $session) {
            $this->assertError($this->refresh($session['refresh']), 401, 'token_invalid');
            $this->assertError($this->request('GET', '/api/auth/me', $this->bearer($session['access'])), 401, 'token_invalid');
        }
        self::assertSame(200, $this->refresh($bystander['refresh'])->getStatusCode());
        self::assertSame(200, $this->request('GET', '/api/auth/me', $this->bearer($bystander['access']))->getStatusCode());
        // The user can sign in again afterwards.
        $this->clock->advance('+1 second');
        self::assertSame(200, $this->login($user->email)->getStatusCode());
    }

    public function testLogoutAllNeedsAnAccessToken(): void
    {
        $this->assertError($this->post('/api/auth/logout-all'), 401, 'token_missing');
    }
}
