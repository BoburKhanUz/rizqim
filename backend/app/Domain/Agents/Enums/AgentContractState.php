<?php

namespace App\Domain\Agents\Enums;

/** Where a contract stands on a day. Never stored: App\Domain\Agents\Pay\Models\AgentContract::state() reads it from its dates. */
enum AgentContractState: string
{
    case AHEAD = 'ahead';
    case RUNNING = 'running';
    case ENDED = 'ended';
    /** Ended before it began: not one day of it counts */
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::AHEAD => 'Hali boshlanmagan',
            self::RUNNING => 'Amalda',
            self::ENDED => 'Tugagan',
            self::CANCELLED => 'Bekor qilingan',
        };
    }
}
