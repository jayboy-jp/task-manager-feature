<?php

declare(strict_types=1);

namespace App\Security;

use App\Config\RateLimitSettings;
use App\Exception\TooManyRequestsException;
use App\Repository\RateLimitRepository;
use Psr\Clock\ClockInterface;

/**
 * Fixed-window counters in MySQL. The increment is one atomic statement and it
 * happens BEFORE the protected work, so parallel requests cannot all slip under
 * the limit. Subjects are namespaced strings (`ip:1.2.3.4`, `user:7`,
 * `ip:1.2.3.4|email:a@b.c`) and only their SHA-256 is stored, which keeps e-mail
 * addresses out of the table.
 */
final class RateLimiter
{
    public function __construct(
        private readonly RateLimitRepository $repository,
        private readonly RateLimitSettings $settings,
        private readonly ClockInterface $clock,
    ) {
    }

    public function hit(RateLimitPolicy $policy, string $subject): RateLimitResult
    {
        ['max' => $max, 'window' => $window] = $this->settings->limit($policy);

        if (!$this->settings->enabled) {
            return new RateLimitResult(true, 0, $max, 0);
        }

        $now = $this->clock->now()->getTimestamp();
        $windowStart = intdiv($now, $window) * $window;
        $hits = $this->repository->hit($policy->value, $this->hash($subject), $windowStart);

        return new RateLimitResult($hits <= $max, $hits, $max, $windowStart + $window - $now);
    }

    /** @throws TooManyRequestsException when the limit is exceeded, carrying Retry-After */
    public function enforce(RateLimitPolicy $policy, string $subject): RateLimitResult
    {
        $result = $this->hit($policy, $subject);
        if (!$result->allowed) {
            throw new TooManyRequestsException($result->retryAfter);
        }

        return $result;
    }

    /** Forgets the current window of one subject (a successful login clears its failed-attempt counter). */
    public function clear(RateLimitPolicy $policy, string $subject): void
    {
        if (!$this->settings->enabled) {
            return;
        }

        ['window' => $window] = $this->settings->limit($policy);
        $windowStart = intdiv($this->clock->now()->getTimestamp(), $window) * $window;
        $this->repository->clear($policy->value, $this->hash($subject), $windowStart);
    }

    /** Deletes windows that ended before the longest configured window began. Returns the rows removed. */
    public function purge(): int
    {
        $longest = 0;
        foreach (RateLimitPolicy::cases() as $policy) {
            $longest = max($longest, $this->settings->limit($policy)['window']);
        }

        return $this->repository->purge($this->clock->now()->getTimestamp() - $longest);
    }

    private function hash(string $subject): string
    {
        return hash('sha256', $subject);
    }
}
