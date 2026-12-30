<?php

namespace App\Domain\Fleet\Enums;

/** Where a week's list of payouts stands (fleet_payout_lists.state). */
enum FleetPayoutState: string
{
    /** Made, and waiting for another person */
    case PENDING = 'pending';
    case APPROVED = 'approved';
    /** Its earnings are free again for the next list */
    case REJECTED = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Tasdiq kutmoqda',
            self::APPROVED => 'Tasdiqlangan',
            self::REJECTED => 'Rad etilgan',
        };
    }
}
