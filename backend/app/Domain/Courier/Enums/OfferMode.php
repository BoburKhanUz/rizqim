<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (docs/PHASE7_PLAN.md Z3, Q1): courier_settings.offer_mode.
 */
enum OfferMode: string
{
    /** As before the app: the order is the courier's at once (no accept, no decline) */
    case ASSIGN = 'assign';
    /** The courier accepts within offer_timeout_s or the order goes on to the next one */
    case OFFER = 'offer';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
