<?php

namespace App\Domain\Agents\Enums;

/** How an agent was paid (agent_payouts.way): by hand in the bank, never by this program and never in cash. */
enum AgentPayWay: string
{
    case CARD = 'card';
    case BANK = 'bank';

    public function label(): string
    {
        return match ($this) {
            self::CARD => 'Kartaga',
            self::BANK => 'Bank hisobiga',
        };
    }
}
