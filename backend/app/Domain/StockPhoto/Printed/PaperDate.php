<?php

namespace App\Domain\StockPhoto\Printed;

use App\Domain\PhotoImport\NameKey;
use Carbon\CarbonImmutable;

/**
 * The date of a paper: "30.12.2026", "30/12/26", "2026-12-30", "30 декабря 2026 г.", "30-dekabr", "2026 yil 30 dekabr".
 * Without a year: the last such day. A day to come, or one long past, is a slip of the reader's: null.
 */
final class PaperDate
{
    /** How the months begin in Uzbek and Russian, in Latin letters (NameKey) */
    private const MONTHS = ['yan' => 1, 'fev' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'iyun' => 6, 'iyul' => 7, 'avg' => 8, 'sen' => 9, 'okt' => 10, 'noy' => 11, 'dek' => 12];

    private const OLDEST_DAYS = 400;

    public static function read(string $text, CarbonImmutable $today): ?string
    {
        [$year, $month, $day] = self::parts($text);
        if ($month === null || $day === null) {
            return null;
        }
        $latest = $today->startOfDay()->addDay(); // the supplier's clock, and the hours around midnight
        if ($year !== null) {
            return self::made($year, $month, $day, $latest);
        }

        return self::made($latest->year, $month, $day, $latest) ?? self::made($latest->year - 1, $month, $day, $latest);
    }

    /** Whether a paper entered today can be of this day (Y-m-d): the same bounds for a date a person types */
    public static function isPossible(string $date, CarbonImmutable $today): bool
    {
        return self::read($date, $today) === $date;
    }

    /**
     * @return array{int|null, int|null, int|null} year, month, day
     */
    private static function parts(string $text): array
    {
        if (preg_match('/(?<!\d)(20\d\d)[-.\/](\d{1,2})[-.\/](\d{1,2})(?!\d)/', $text, $parts) === 1) {
            return [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
        }
        if (preg_match('/(?<!\d)(\d{1,2}) ?[-.,\/] ?(\d{1,2})(?: ?[-.,\/] ?(20\d\d|\d\d))?(?!\d)/', $text, $parts) === 1) {
            return [isset($parts[3]) ? (int) $parts[3] % 2000 + 2000 : null, (int) $parts[2], (int) $parts[1]];
        }
        $month = null;
        foreach (preg_split('/[^\p{L}\'’‘ʻʼ]+/u', $text) ?: [] as $word) {
            $key = NameKey::of($word);
            foreach (self::MONTHS as $begins => $number) {
                if (str_starts_with($key, $begins)) {
                    $month ??= $number;
                }
            }
        }
        if ($month === null) {
            return [null, null, null];
        }
        $year = preg_match('/(?<!\d)(20\d\d)(?!\d)/', $text, $parts) === 1 ? (int) $parts[1] : null;
        $day = preg_match('/(?<!\d)(\d{1,2})(?!\d)/', $text, $parts) === 1 ? (int) $parts[1] : null;

        return [$year, $month, $day];
    }

    private static function made(int $year, int $month, int $day, CarbonImmutable $latest): ?string
    {
        if (!checkdate($month, $day, $year)) {
            return null;
        }
        $date = $latest->setDate($year, $month, $day);

        return $date->greaterThan($latest) || $date->lessThan($latest->subDays(self::OLDEST_DAYS)) ? null : $date->toDateString();
    }
}
