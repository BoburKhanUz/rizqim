<?php

namespace App\Domain\Agents\Enums;

/** What an agent says is wrong with their pay (agent_disputes.kind). */
enum AgentDisputeKind: string
{
    case ORDERS = 'orders';
    case OPENING = 'opening';
    /** Said in their own words, which are needed then */
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ORDERS => 'Buyurtma kam yozilgan',
            self::OPENING => 'Ochilgan joy haqi yozilmagan',
            self::OTHER => 'Boshqa',
        };
    }
}
