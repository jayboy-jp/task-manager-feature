<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Tests\Support\AuthTestCase;
use Tests\Support\TokenFactory;

/** The global limit (RATE_LIMIT_GLOBAL_*) lowered to 3 per minute so it can be reached. */
final class RateLimitMiddlewareTest extends AuthTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->boot(['RATE_LIMIT_ENABLED' => 'true', 'RATE_LIMIT_GLOBAL_MAX' => '3', 'RATE_LIMIT_GLOBAL_WINDOW' => '60']);
    }

    public function testAuthenticatedRoutesAreLimitedPerUser(): void
    {
        $user = $this->users()->create();
        $other = $this->users()->create();
        $headers = $this->bearer($this->container->get(TokenFactory::class)->valid($user));
        $otherHeaders = $this->bearer($this->container->get(TokenFactory::class)->valid($other));

        for ($i = 0; $i < 3; ++$i) {
            self::assertSame(200, $this->request('GET', '/api/auth/me', $headers)->getStatusCode());
        }
        $limited = $this->request('GET', '/api/auth/me', $headers);

        $this->assertError($limited, 429, 'too_many_requests');
        self::assertSame('60', $limited->getHeaderLine('Retry-After'));
        self::assertSame(200, $this->request('GET', '/api/auth/me', $otherHeaders)->getStatusCode(), 'another user has their own counter');
        // The counter is per user, not per address: the same user from elsewhere is still limited.
        $this->assertError($this->request('GET', '/api/auth/me', $headers, null, ['REMOTE_ADDR' => '198.51.100.77']), 429, 'too_many_requests');
    }

    public function testAnonymousRoutesAreLimitedPerAddressAndAForwardedHeaderDoesNotHelp(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->assertError($this->post('/api/auth/login', []), 422, 'validation_failed');
        }

        $this->assertError($this->post('/api/auth/login', [], ['X-Forwarded-For' => '192.0.2.99']), 429, 'too_many_requests');
        $this->assertError($this->post('/api/auth/login', [], [], ['REMOTE_ADDR' => '198.51.100.77']), 422, 'validation_failed');
    }

    public function testTheAuthenticationCheckComesBeforeTheLimit(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->assertError($this->request('GET', '/api/auth/me'), 401, 'token_missing');
        }
    }

    public function testTheCsrfCheckComesBeforeTheLimitOnCookieRoutes(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->assertError($this->refresh(null, []), 403, 'csrf_failed');
        }
        self::assertSame(0, $this->countRows('rate_limits'));
    }

    public function testTheLimitStartsOverInTheNextWindow(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->post('/api/auth/login', []);
        }
        $this->assertError($this->post('/api/auth/login', []), 429, 'too_many_requests');

        $this->clock->advance('+60 seconds');

        $this->assertError($this->post('/api/auth/login', []), 422, 'validation_failed');
    }

    public function testHealthIsNeverLimited(): void
    {
        for ($i = 0; $i < 6; ++$i) {
            self::assertSame(200, $this->request('GET', '/api/health')->getStatusCode());
        }
    }
}
