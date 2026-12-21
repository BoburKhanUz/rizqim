<?php

namespace App\Domain\Analytics;

/**
 * T4 step 13 (T4 design, B0 review outcomes): platform_customer_stats.acquisition — what brought the customer, a
 * copy of their first touch (user_attributions, users.referred_by) taken by the nightly rollup so that the admin
 * reports read the rollup alone. Stored data: never renumber. A privacy request (AnalyticsErasure) puts it back to
 * ORGANIC together with campaign_id and attributed_store_id.
 */
enum Acquisition: int
{
    /** No first touch on record (or it was erased) */
    case ORGANIC = 0;

    /** A friend's invitation */
    case REFERRAL = 1;

    /** A campaign link (campaign_id says which) */
    case CAMPAIGN = 2;

    /** A store's own link (attributed_store_id says which) */
    case STORE_LINK = 3;
}
