<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/** A clock that only moves when the test says so. */
final class FrozenClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct(string $at = '2026-11-27 10:00:00')
    {
        $this->now = new DateTimeImmutable($at, new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function set(string $at): void
    {
        $this->now = new DateTimeImmutable($at, new DateTimeZone('UTC'));
    }

    /** @param string $interval anything DateTimeImmutable::modify accepts, e.g. "+16 minutes" */
    public function advance(string $interval): void
    {
        $this->now = $this->now->modify($interval);
    }
}
