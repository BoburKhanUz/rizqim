<?php

namespace App\Enums;

use App\Domain\Analytics\Acquisition;

/**
 * T4 step 15 (T4 design 5): what brought a customer, as the admin API names it (the stored integer is
 * App\Domain\Analytics\Acquisition; this is its wire form, so the OpenAPI spec has a real enum).
 */
enum AcquisitionKind: string
{
    case Organic = 'organic';
    case Referral = 'referral';
    case Campaign = 'campaign';
    case StoreLink = 'store_link';

    public static function fromStored(Acquisition $acquisition): self
    {
        return match ($acquisition) {
            Acquisition::ORGANIC => self::Organic,
            Acquisition::REFERRAL => self::Referral,
            Acquisition::CAMPAIGN => self::Campaign,
            Acquisition::STORE_LINK => self::StoreLink,
        };
    }

    public function stored(): Acquisition
    {
        return match ($this) {
            self::Organic => Acquisition::ORGANIC,
            self::Referral => Acquisition::REFERRAL,
            self::Campaign => Acquisition::CAMPAIGN,
            self::StoreLink => Acquisition::STORE_LINK,
        };
    }
}
