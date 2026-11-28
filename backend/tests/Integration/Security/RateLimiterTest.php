<?php

declare(strict_types=1);

namespace Tests\Integration\Security;

use App\Exception\TooManyRequestsException;
use App\Security\RateLimiter;
use App\Security\RateLimitPolicy;
use Tests\Support\IntegrationTestCase;

/** Fixed windows against real MySQL, with a frozen clock. Defaults: login_ip_email 5 per 900 s, forgot_email 3 per 3600 s. */
final class RateLimiterTest extends IntegrationTestCase
{
    private RateLimiter $limiter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boot(['RATE_LIMIT_ENABLED' => 'true']);
        $this->limiter = $this->container->get(RateLimiter::class);
    }

    public function testHitsAreAllowedUpToTheLimitAndRefusedAfterwards(): void
    {
        $policy = RateLimitPolicy::LoginIpEmail;

        for ($expected = 1; $expected <= 5; ++$expected) {
            $result = $this->limiter->hit($policy, 'ip:1.1.1.1|email:a@example.com');
            self::assertTrue($result->allowed);
            self::assertSame($expected, $result->hits);
            self::assertSame(5, $result->limit);
        }

        $sixth = $this->limiter->hit($policy, 'ip:1.1.1.1|email:a@example.com');
        self::assertFalse($sixth->allowed);
        self::assertSame(6, $sixth->hits);
    }

    public function testRetryAfterIsTheTimeLeftInTheWindow(): void
    {
        // 10:00:00 is a window boundary for 900 s windows; 10:04:30 leaves 10 minutes and 30 s.
        $this->clock->set('2026-11-27 10:04:30');

        self::assertSame(630, $this->limiter->hit(RateLimitPolicy::LoginIpEmail, 'x')->retryAfter);
    }

    public function testTheCounterStartsOverInTheNextWindow(): void
    {
        $subject = 'ip:1.1.1.1|email:a@example.com';
        for ($i = 0; $i < 6; ++$i) {
            $this->limiter->hit(RateLimitPolicy::LoginIpEmail, $subject);
        }
        self::assertFalse($this->limiter->hit(RateLimitPolicy::LoginIpEmail, $subject)->allowed);

        $this->clock->advance('+900 seconds');

        $result = $this->limiter->hit(RateLimitPolicy::LoginIpEmail, $subject);
        self::assertTrue($result->allowed);
        self::assertSame(1, $result->hits);
    }

    public function testSubjectsAndPoliciesAreCountedSeparately(): void
    {
        $this->limiter->hit(RateLimitPolicy::LoginIpEmail, 'ip:1.1.1.1|email:a@example.com');
        $this->limiter->hit(RateLimitPolicy::LoginIpEmail, 'ip:1.1.1.1|email:a@example.com');

        self::assertSame(1, $this->limiter->hit(RateLimitPolicy::LoginIpEmail, 'ip:1.1.1.1|email:b@example.com')->hits);
        self::assertSame(1, $this->limiter->hit(RateLimitPolicy::LoginIp, 'ip:1.1.1.1|email:a@example.com')->hits);
    }

    public function testEnforceThrowsWithRetryAfterOnceTheLimitIsExceeded(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->limiter->enforce(RateLimitPolicy::ForgotEmail, 'email:a@example.com');
        }

        try {
            $this->limiter->enforce(RateLimitPolicy::ForgotEmail, 'email:a@example.com');
            self::fail('Expected TooManyRequestsException.');
        } catch (TooManyRequestsException $e) {
            self::assertSame(429, $e->status());
            self::assertSame('3600', $e->headers()['Retry-After']);
        }
    }

    public function testClearForgetsTheCurrentWindowOfOneSubject(): void
    {
        for ($i = 0; $i < 4; ++$i) {
            $this->limiter->hit(RateLimitPolicy::LoginIpEmail, 'k');
        }

        $this->limiter->clear(RateLimitPolicy::LoginIpEmail, 'k');

        self::assertSame(1, $this->limiter->hit(RateLimitPolicy::LoginIpEmail, 'k')->hits);
    }

    public function testOnlyAHashOfTheSubjectIsStored(): void
    {
        $this->limiter->hit(RateLimitPolicy::ForgotEmail, 'email:secret.person@example.com');

        $row = $this->row('SELECT bucket, subject_hash, window_start, hits FROM rate_limits');
        self::assertIsArray($row);
        self::assertSame('forgot_email', $row['bucket']);
        self::assertSame(hash('sha256', 'email:secret.person@example.com'), $row['subject_hash']);
        self::assertSame(3600 * intdiv($this->clock->now()->getTimestamp(), 3600), (int) $row['window_start']);
    }

    public function testPurgeRemovesWindowsThatAreOver(): void
    {
        $this->limiter->hit(RateLimitPolicy::LoginIpEmail, 'old');
        $this->clock->advance('+2 hours');
        $this->limiter->hit(RateLimitPolicy::LoginIpEmail, 'current');

        self::assertSame(1, $this->limiter->purge());
        self::assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM rate_limits'));
    }

    public function testNothingIsCountedOrStoredWhenRateLimitingIsDisabled(): void
    {
        $this->boot(['RATE_LIMIT_ENABLED' => 'false']);
        $limiter = $this->container->get(RateLimiter::class);

        for ($i = 0; $i < 20; ++$i) {
            self::assertTrue($limiter->hit(RateLimitPolicy::LoginIpEmail, 'k')->allowed);
        }
        $limiter->clear(RateLimitPolicy::LoginIpEmail, 'k');

        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM rate_limits'));
    }
}
