<?php

declare(strict_types=1);

namespace App\Ai;

use DateTimeImmutable;

/**
 * Finds the first relative or absolute date phrase in a text ("tomorrow", "next friday", "in 2 weeks", "3 Dec")
 * and resolves it against a reference day. Pure and deterministic. Rules and their order are section 7.5 of
 * docs/architecture.md; the more specific phrases are tried first so "day after tomorrow" never reads as "tomorrow".
 */
final class DatePhraseParser
{
    private const WEEKDAYS = ['monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6, 'sunday' => 7];
    private const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];
    private const UNIT_MODIFIERS = ['day' => '+%d days', 'week' => '+%d weeks', 'month' => '+%d months'];

    /** The words that may introduce a date and belong to the phrase, so they leave the title together with it. */
    private const LEAD = '(?:(?:by|on|due|due\s+on|due\s+by|before|until|till|for)\s+)?';

    /**
     * @return array{date: string, phrase: string}|null phrase is the matched text including a leading preposition
     */
    public function find(string $text, string $today): ?array
    {
        $base = new DateTimeImmutable($today);
        $weekdays = implode('|', array_keys(self::WEEKDAYS));
        $monthNames = '(?:jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?'
            . '|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)';
        $ordinal = '(\d{1,2})(?:st|nd|rd|th)?';

        $rules = [
            ['(\d{4})-(\d{2})-(\d{2})', fn (array $m): ?DateTimeImmutable => $this->ymd((int) $m[1], (int) $m[2], (int) $m[3])],
            ['day\s+after\s+tomorrow', static fn (array $m): DateTimeImmutable => $base->modify('+2 days')],
            ['tomorrow|tmrw|tmr', static fn (array $m): DateTimeImmutable => $base->modify('+1 day')],
            ['today|tonight', static fn (array $m): DateTimeImmutable => $base],
            ['in\s+(\d{1,3}|an?)\s+(day|week|month)s?', fn (array $m): DateTimeImmutable => $this->offset($base, $m[1], $m[2])],
            ['end\s+of\s+(?:the\s+)?(week|month)', fn (array $m): DateTimeImmutable => $this->endOf($base, $m[1])],
            ['next\s+(week|month)', fn (array $m): DateTimeImmutable => $base->modify($m[1] === 'week' ? '+7 days' : '+1 month')],
            ['this\s+weekend', fn (array $m): DateTimeImmutable => $this->weekday($base, 6, false)],
            ["next\\s+({$weekdays})", fn (array $m): DateTimeImmutable => $this->nextWeek($base, self::WEEKDAYS[strtolower($m[1])])],
            ["this\\s+({$weekdays})", fn (array $m): DateTimeImmutable => $this->weekday($base, self::WEEKDAYS[strtolower($m[1])], false)],
            ["({$weekdays})", fn (array $m): DateTimeImmutable => $this->weekday($base, self::WEEKDAYS[strtolower($m[1])], true)],
            [
                "{$ordinal}\\s+(?:of\\s+)?({$monthNames})\\.?(?:,?\\s+(\\d{4}))?",
                fn (array $m): ?DateTimeImmutable => $this->monthDay($base, $m[2], (int) $m[1], $m[3] ?? null),
            ],
            [
                "({$monthNames})\\.?\\s+{$ordinal}(?:,?\\s+(\\d{4}))?",
                fn (array $m): ?DateTimeImmutable => $this->monthDay($base, $m[1], (int) $m[2], $m[3] ?? null),
            ],
        ];

        foreach ($rules as [$pattern, $resolve]) {
            if (preg_match('~\b' . self::LEAD . '(?:' . $pattern . ')\b~iu', $text, $m) !== 1) {
                continue;
            }
            // Group 0 is the whole phrase; the rule's own groups start after the optional lead, which has none.
            $date = $resolve($m);
            if ($date !== null) {
                return ['date' => $date->format('Y-m-d'), 'phrase' => $m[0]];
            }
        }

        return null;
    }

    private function ymd(int $year, int $month, int $day): ?DateTimeImmutable
    {
        if ($year < 1970 || $year > 2100 || !checkdate($month, $day, $year)) {
            return null;
        }

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    private function offset(DateTimeImmutable $base, string $amount, string $unit): DateTimeImmutable
    {
        $count = is_numeric($amount) ? (int) $amount : 1;

        return $base->modify(sprintf(self::UNIT_MODIFIERS[strtolower($unit)], $count));
    }

    private function endOf(DateTimeImmutable $base, string $unit): DateTimeImmutable
    {
        if (strtolower($unit) === 'month') {
            return $base->modify('last day of this month');
        }

        return $this->weekday($base, 5, false);
    }

    /** The next given weekday (1 = Monday): $strict skips today, otherwise today counts when it matches. */
    private function weekday(DateTimeImmutable $base, int $weekday, bool $strict): DateTimeImmutable
    {
        $ahead = ($weekday - (int) $base->format('N') + 7) % 7;
        if ($ahead === 0 && $strict) {
            $ahead = 7;
        }

        return $base->modify("+{$ahead} days");
    }

    /** "next friday": that weekday of the following calendar week (Monday-based). */
    private function nextWeek(DateTimeImmutable $base, int $weekday): DateTimeImmutable
    {
        $nextMonday = $base->modify('+' . (8 - (int) $base->format('N')) . ' days');

        return $nextMonday->modify('+' . ($weekday - 1) . ' days');
    }

    /** Without a year the date is the next one that is not in the past. */
    private function monthDay(DateTimeImmutable $base, string $month, int $day, ?string $year): ?DateTimeImmutable
    {
        $number = self::MONTHS[strtolower(substr($month, 0, 3))];
        if ($year !== null) {
            return $this->ymd((int) $year, $number, $day);
        }

        $current = (int) $base->format('Y');
        $date = $this->ymd($current, $number, $day);
        if ($date !== null && $date < $base) {
            $date = $this->ymd($current + 1, $number, $day);
        }

        return $date;
    }
}
