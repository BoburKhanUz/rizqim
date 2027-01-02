<?php

namespace App\Domain\Agents\Enums;

/** How an agent works for RIZQIM (agent_contracts.kind), and so who pays the taxes of what they earn. */
enum AgentContractKind: string
{
    /** A civil-law contract: RIZQIM withholds the income tax and pays the social tax on top */
    case GPX = 'gpx';
    /** A sole trader: pays their own taxes, nothing is withheld */
    case YATT = 'yatt';

    public function label(): string
    {
        return match ($this) {
            self::GPX => 'Fuqarolik-huquqiy shartnoma',
            self::YATT => 'YaTT shartnomasi',
        };
    }
}
