<?php

declare(strict_types=1);

namespace App\Http;

use App\Config\AppSettings;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * Builds the Set-Cookie header value of the refresh token. HttpOnly keeps it away from scripts, SameSite=Strict
 * keeps it off cross-site requests, and Path=/api/auth means the browser sends it to the two endpoints that
 * need it and nowhere else.
 */
final class RefreshCookie
{
    public const NAME = 'tm_refresh';

    public function __construct(
        private readonly AppSettings $app,
        private readonly ClockInterface $clock,
    ) {
    }

    public function issue(string $token, DateTimeImmutable $expiresAt): string
    {
        $maxAge = max(0, $expiresAt->getTimestamp() - $this->clock->now()->getTimestamp());

        return $this->build($token, $maxAge);
    }

    public function clear(): string
    {
        return $this->build('', 0);
    }

    private function build(string $value, int $maxAge): string
    {
        return sprintf(
            '%s=%s; Max-Age=%d; Path=/api/auth; HttpOnly; SameSite=Strict%s',
            self::NAME,
            $value,
            $maxAge,
            $this->app->secureCookies() ? '; Secure' : '',
        );
    }
}
