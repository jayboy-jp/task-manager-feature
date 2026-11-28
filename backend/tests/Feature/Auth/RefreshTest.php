<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AuthTestCase;

final class RefreshTest extends AuthTestCase
{
    public function testItRotatesTheCookieAndIssuesAnAccessToken(): void
    {
        $session = $this->signIn($this->users()->create('jane@example.com'));
        $this->clock->advance('+14 minutes');

        $response = $this->refresh($session['refresh']);

        self::assertSame(200, $response->getStatusCode());
        $newCookie = $this->refreshCookie($response);
        self::assertNotSame($session['refresh'], $newCookie);
        self::assertNotSame($session['access'], $this->accessToken($response));
        self::assertSame(900, $this->data($response)['expires_in']);
        self::assertSame(200, $this->request('GET', '/api/auth/me', $this->bearer($this->accessToken($response)))->getStatusCode());
        self::assertSame(2, $this->countRows('refresh_tokens'));
        self::assertSame(1, $this->countRows('refresh_tokens', 'rotated_at IS NOT NULL'));
        self::assertSame(200, $this->refresh($newCookie)->getStatusCode(), 'the successor can be rotated again');
    }

    public function testTheSessionCarriesTheCurrentRoleNotTheOldOne(): void
    {
        $user = $this->users()->create('jane@example.com');
        $session = $this->signIn($user);
        $this->pdo->exec('UPDATE users SET role_id = ' . Role::Admin->id() . " WHERE id = {$user->id}");

        $data = $this->data($this->refresh($session['refresh']));

        self::assertIsArray($data['user']);
        self::assertSame('admin', $data['user']['role']);
    }

    public function testAMissingCookieIs401TokenMissing(): void
    {
        $this->assertError($this->refresh(null), 401, 'token_missing');
    }

    public function testAnUnknownOrGarbageCookieIs401TokenInvalidAndTheCookieIsCleared(): void
    {
        foreach ([str_repeat('a', 64), 'garbage'] as $value) {
            $response = $this->refresh($value);

            $this->assertError($response, 401, 'token_invalid');
            self::assertStringStartsWith('tm_refresh=; Max-Age=0; Path=/api/auth; HttpOnly; SameSite=Strict', $response->getHeaderLine('Set-Cookie'));
        }
    }

    public function testAnExpiredSessionIs401TokenExpired(): void
    {
        $session = $this->signIn($this->users()->create());
        $this->clock->advance('+8 days');

        $this->assertError($this->refresh($session['refresh']), 401, 'token_expired');
    }

    public function testTheSessionEndsThirtyDaysAfterLoginHoweverOftenItIsRefreshed(): void
    {
        $token = $this->signIn($this->users()->create())['refresh'];
        for ($i = 0; $i < 4; ++$i) {
            $this->clock->advance('+6 days');
            $response = $this->refresh($token);
            self::assertSame(200, $response->getStatusCode());
            $token = $this->refreshCookie($response);
        }
        // Day 24 + 7 days of sliding window would be day 31: the cookie is capped at the 6 days left of the 30.
        $last = $this->refresh($token);
        self::assertStringContainsString('Max-Age=518400', $last->getHeaderLine('Set-Cookie'));
        $token = $this->refreshCookie($last);

        $this->clock->advance('+6 days');
        $this->assertError($this->refresh($token), 401, 'token_expired');
    }

    public function testReplayingARotatedTokenInsideTheLeewayIsTolerated(): void
    {
        $session = $this->signIn($this->users()->create());
        $first = $this->refresh($session['refresh']);
        $this->clock->advance('+10 seconds');

        $duplicate = $this->refresh($session['refresh']);

        self::assertSame(200, $first->getStatusCode());
        self::assertSame(200, $duplicate->getStatusCode());
        self::assertNotSame($this->refreshCookie($first), $this->refreshCookie($duplicate));
        self::assertSame(0, $this->countRows('refresh_tokens', 'revoked_at IS NOT NULL'));
    }

    public function testReplayingARotatedTokenLaterRevokesTheWholeSessionForBothParties(): void
    {
        $session = $this->signIn($this->users()->create());
        $legitimate = $this->refresh($session['refresh']);
        $this->clock->advance('+11 seconds');

        $thief = $this->refresh($session['refresh']);

        $this->assertError($thief, 401, 'token_invalid');
        self::assertStringContainsString('Max-Age=0', $thief->getHeaderLine('Set-Cookie'));
        $this->assertError($this->refresh($this->refreshCookie($legitimate)), 401, 'token_invalid');
        self::assertSame(1, $this->countRows('audit_logs', "action = 'auth.refresh_reuse_detected'"));
    }

    public function testACrossSiteRequestWithoutTheCustomHeaderIsRefused(): void
    {
        $session = $this->signIn($this->users()->create());

        $this->assertError($this->refresh($session['refresh'], []), 403, 'csrf_failed');
        $this->assertError($this->refresh($session['refresh'], ['X-Requested-With' => 'fetch']), 403, 'csrf_failed');
        self::assertSame(0, $this->countRows('refresh_tokens', 'rotated_at IS NOT NULL'), 'nothing was rotated');
    }

    /** @return iterable<string, array{array<string, string>, int}> */
    public static function origins(): iterable
    {
        yield 'no Origin (non-browser client)' => [[], 200];
        yield 'APP_URL' => [['Origin' => 'http://localhost:8080'], 200];
        yield 'configured CORS origin' => [['Origin' => 'http://localhost:5173'], 200];
        yield 'same host as the request, other spelling' => [['Origin' => 'http://127.0.0.1:8080', 'Host' => '127.0.0.1:8080'], 200];
        yield 'foreign origin' => [['Origin' => 'https://evil.example'], 403];
        yield 'foreign origin claiming our host' => [['Origin' => 'https://evil.example', 'Host' => 'localhost:8080'], 403];
        yield 'same host, other port' => [['Origin' => 'http://127.0.0.1:9999', 'Host' => '127.0.0.1:8080'], 403];
        yield 'opaque origin' => [['Origin' => 'null'], 403];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('origins')]
    public function testTheOriginHeaderIsCheckedWhenPresent(array $headers, int $status): void
    {
        $session = $this->signIn($this->users()->create());

        $response = $this->refresh($session['refresh'], self::CSRF + $headers);

        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        if ($status === 403) {
            $this->assertError($response, 403, 'csrf_failed');
        }
    }

    public function testADeactivatedUserCannotRefresh(): void
    {
        $user = $this->users()->create();
        $session = $this->signIn($user);
        $this->pdo->exec("UPDATE users SET is_active = 0 WHERE id = {$user->id}");

        $this->assertError($this->refresh($session['refresh']), 401, 'token_invalid');
    }
}
