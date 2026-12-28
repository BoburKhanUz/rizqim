<?php

namespace App\Domain\Partner\Http;

use Carbon\CarbonInterface;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 6.2, 6.3): every time in an answer and in a push of the partner app: ISO 8601 in UTC with
 * milliseconds, `2027-01-15T08:00:15.250Z`. The app ignores a time without a zone (ALERT_NOTES.md).
 */
final class PartnerTime
{
    public const FORMAT = 'Y-m-d\TH:i:s.v\Z';

    public static function iso(CarbonInterface $time): string
    {
        return $time->copy()->utc()->format(self::FORMAT);
    }

    public static function isoOrNull(?CarbonInterface $time): ?string
    {
        return $time !== null ? self::iso($time) : null;
    }
}
