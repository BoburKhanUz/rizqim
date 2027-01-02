<?php

namespace App\Domain\Agents\Enums;

/** Whether a field agent may work. Computed (App\Domain\Agents\Models\Agent::state()), never stored. */
enum AgentState: string
{
    /** Invited; the link has not been used */
    case INVITED = 'invited';
    case ACTIVE = 'active';
    case BLOCKED = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::INVITED => 'Taklif yuborilgan',
            self::ACTIVE => 'Ishlayapti',
            self::BLOCKED => 'Bloklangan',
        };
    }
}
