<?php

namespace App\Domain\Partner\Settings;

/**
 * Phase 8, H2 (docs/PHASE8_PLAN.md 6.8): why a number is not added to a branch's SMS settings (PartnerAnswer says it).
 */
enum PhoneRefusal
{
    case PHONE_EXISTS;
    case PHONE_LIMIT;
    case CODE_INVALID;
    case CODE_EXPIRED;
}
