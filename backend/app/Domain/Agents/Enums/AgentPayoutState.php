<?php

namespace App\Domain\Agents\Enums;

/** Where a list of agents' payouts stands (agent_payout_lists.state). */
enum AgentPayoutState: string
{
    /** Made, and waiting for a superadmin who is another person */
    case PENDING = 'pending';
    case APPROVED = 'approved';
    /** Its entries are free again for the next list */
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
