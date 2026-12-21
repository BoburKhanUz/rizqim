<?php

namespace App\Enums;

/** T3 step 4: the `status` filter of GET /admin/marketing/campaigns. */
enum CampaignStatusFilter: string
{
    case ACTIVE = 'active';
    case INACTIVE = 'inactive';
    case ALL = 'all';
}
