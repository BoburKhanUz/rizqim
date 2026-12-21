<?php

namespace App\Enums;

/**
 * T4 step 15 (T4 design 5): the segment of the admin's cohort table (platform_cohort_stats.segment). `campaign` needs
 * a campaign id (stored as `campaign:<id>`). `store_link` is included although the design's list stops at campaign:
 * the rollup writes that segment and the acquisition table has the same kind.
 */
enum CohortSegmentKind: string
{
    case All = 'all';
    case Organic = 'organic';
    case Referral = 'referral';
    case Campaign = 'campaign';
    case StoreLink = 'store_link';

    /** The value of platform_cohort_stats.segment */
    public function stored(?int $campaignId = null): string
    {
        return $this === self::Campaign ? 'campaign:' . (int) $campaignId : $this->value;
    }
}
