<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\Time;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FrozenClock;

final class TimeTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function clientZones(): iterable
    {
        yield 'canonical' => ['Asia/Kolkata', 'Asia/Kolkata'];
        yield 'utc' => ['UTC', 'UTC'];
        yield 'alias Chrome reports for India' => ['Asia/Calcutta', 'Asia/Calcutta'];
        yield 'alias of UTC' => ['Etc/UTC', 'Etc/UTC'];
        yield 'unknown' => ['Mars/Olympus', null];
        yield 'offset' => ['+05:30', null];
        yield 'abbreviation' => ['EST', null];
        yield 'path traversal' => ['../../etc/passwd', null];
        yield 'empty' => ['', null];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('clientZones')]
    public function testClientZoneAcceptsIanaNamesAndAliasesOnly(string $name, ?string $expected): void
    {
        self::assertSame($expected, Time::clientZone($name)?->getName());
    }

    public function testToIsoUsesUtcWholeSecondsAndZSuffix(): void
    {
        $local = new DateTimeImmutable('2026-11-27 15:45:30.987654', new DateTimeZone('Asia/Kolkata'));

        self::assertSame('2026-11-27T10:15:30Z', Time::toIso($local));
        self::assertNull(Time::toIso(null));
    }

    public function testToDbTruncatesFractionsAndConvertsToUtc(): void
    {
        $at = new DateTimeImmutable('2026-11-27 23:30:59.999999', new DateTimeZone('America/New_York'));

        self::assertSame('2026-11-28 04:30:59', Time::toDb($at));
    }

    public function testFromDbReadsTheColumnAsUtc(): void
    {
        $at = Time::fromDb('2026-11-27 10:15:30');

        self::assertNotNull($at);
        self::assertSame('UTC', $at->getTimezone()->getName());
        self::assertSame('2026-11-27T10:15:30+00:00', $at->format('c'));
        self::assertNull(Time::fromDb(null));
    }

    public function testRoundTripKeepsTheInstant(): void
    {
        $at = new DateTimeImmutable('2026-03-01 00:00:01', new DateTimeZone('UTC'));

        self::assertEquals($at, Time::fromDb(Time::toDb($at)));
    }

    public function testTodayFollowsTheViewersTimeZone(): void
    {
        $clock = new FrozenClock('2026-11-27 20:00:00');

        self::assertSame('2026-11-27', Time::today($clock, new DateTimeZone('UTC')));
        self::assertSame('2026-11-28', Time::today($clock, new DateTimeZone('Asia/Kolkata')));
        self::assertSame('2026-11-27', Time::today($clock, new DateTimeZone('America/Los_Angeles')));
    }
}
