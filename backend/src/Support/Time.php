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

    /**
     * Legacy zone names that browsers still report (ICU keeps them), with their current IANA names. PHP builds that
     * use the operating system's tz database (the Debian and Ubuntu packages) dropped the legacy names, so a visitor
     * whose Chrome says Asia/Calcutta would be rejected there; PHP's bundled database, which the Docker image uses,
     * still knows them. Only well-known names are listed: anything else is still rejected.
     *
     * @var array<string, string>
     */
    private const LEGACY_ZONES = [
        'Asia/Calcutta' => 'Asia/Kolkata',
        'Asia/Katmandu' => 'Asia/Kathmandu',
        'Asia/Saigon' => 'Asia/Ho_Chi_Minh',
        'Asia/Rangoon' => 'Asia/Yangon',
        'Asia/Dacca' => 'Asia/Dhaka',
        'Asia/Thimbu' => 'Asia/Thimphu',
        'Asia/Ulan_Bator' => 'Asia/Ulaanbaatar',
        'Asia/Macao' => 'Asia/Macau',
        'Asia/Ujung_Pandang' => 'Asia/Makassar',
        'Asia/Istanbul' => 'Europe/Istanbul',
        'Europe/Kiev' => 'Europe/Kyiv',
        'America/Buenos_Aires' => 'America/Argentina/Buenos_Aires',
        'America/Indianapolis' => 'America/Indiana/Indianapolis',
        'America/Louisville' => 'America/Kentucky/Louisville',
        'America/Godthab' => 'America/Nuuk',
        'Atlantic/Faeroe' => 'Atlantic/Faroe',
        'Pacific/Truk' => 'Pacific/Chuuk',
        'Pacific/Ponape' => 'Pacific/Pohnpei',
    ];

    private function __construct()
    {
    }

    /**
     * A client-reported IANA zone, or null for anything else (offsets, abbreviations, garbage). Browsers report
     * backward-compatible aliases such as Asia/Calcutta or Etc/UTC, which listIdentifiers() omits by default, so the
     * alias list is searched too; bare abbreviations in it (EST, MST) have no slash and stay rejected. A well-known
     * legacy name that this PHP build no longer lists is answered with its current zone: same rules, newer name.
     */
    public static function clientZone(string $name): ?DateTimeZone
    {
        if ($name !== 'UTC' && !str_contains($name, '/')) {
            return null;
        }
        if (in_array($name, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            return new DateTimeZone($name);
        }

        return self::legacyZone($name);
    }

    private static function legacyZone(string $name): ?DateTimeZone
    {
        $current = self::LEGACY_ZONES[$name] ?? null;

        return $current !== null && in_array($current, DateTimeZone::listIdentifiers(), true)
            ? new DateTimeZone($current)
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
