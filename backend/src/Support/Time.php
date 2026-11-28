<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/** The only conversions between PHP dates, MySQL DATETIME strings and API timestamps. Everything is UTC. */
final class Time
{
    private const DB_FORMAT = 'Y-m-d H:i:s';
    private const ISO_FORMAT = 'Y-m-d\TH:i:s\Z';

    private function __construct()
    {
    }

    /**
     * A client-reported IANA zone, or null for anything else (offsets, abbreviations, garbage). Browsers report
     * backward-compatible aliases such as Asia/Calcutta or Etc/UTC, which listIdentifiers() omits by default, so the
     * alias list is searched too; bare abbreviations in it (EST, MST) have no slash and stay rejected.
     */
    public static function clientZone(string $name): ?DateTimeZone
    {
        $iana = $name === 'UTC' || str_contains($name, '/');

        return $iana && in_array($name, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? new DateTimeZone($name)
            : null;
    }

    /** API timestamp, whole seconds, e.g. 2026-11-27T10:15:30Z. */
    public static function toIso(?DateTimeInterface $at): ?string
    {
        return $at === null ? null : self::utc($at)->format(self::ISO_FORMAT);
    }

    /** Reads a DATETIME column (the connection runs in UTC) as an immutable UTC instant. */
    public static function fromDb(?string $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    /**
     * Bind format for DATETIME columns: UTC, whole seconds. Never pass a value with microseconds to MySQL,
     * it ROUNDS them and could store an instant up to a second in the future.
     */
    public static function toDb(DateTimeInterface $at): string
    {
        return self::utc($at)->format(self::DB_FORMAT);
    }

    /** The calendar date (Y-m-d) it currently is for a viewer in $zone. */
    public static function today(ClockInterface $clock, DateTimeZone $zone): string
    {
        return $clock->now()->setTimezone($zone)->format('Y-m-d');
    }

    private static function utc(DateTimeInterface $at): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($at)->setTimezone(new DateTimeZone('UTC'));
    }
}
