<?php

namespace App\Domain\Analytics;

/**
 * Wave P, step 2 (docs/ANALYTICS_PLAN.md A.3, A.4): what an app_open's start_param was, kept as props.start_kind. The
 * raw start_param never is (an invite token, a referrer's id, a store's uuid).
 */
enum StartKind: string
{
    case NONE = 'none';
    case CAMPAIGN = 'campaign';
    case REFERRAL = 'referral';
    case STORE = 'store';
    case INVITE = 'invite';
    case UNKNOWN = 'unknown';

    /**
     * T3 step 4: user_attributions.start_kind (a smallint). Only the kinds a first touch can have; the others never
     * get a row.
     */
    public function code(): ?int
    {
        return match ($this) {
            self::CAMPAIGN => 1,
            self::REFERRAL => 2,
            self::STORE => 3,
            default => null,
        };
    }
}
