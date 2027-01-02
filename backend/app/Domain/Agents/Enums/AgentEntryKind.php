<?php

namespace App\Domain\Agents\Enums;

/** What a line of an agent's pay is for (agent_entries.kind). */
enum AgentEntryKind: string
{
    /** A place of theirs is open and its first customers have come */
    case OPENING = 'opening';
    /** A part of what RIZQIM kept of an order's commission */
    case SHARE = 'share';
    /** What a month lacked up to the least an agent gets */
    case FLOOR = 'floor';
    /** Written by a person of the office, with a reason the agent reads */
    case CORRECTION = 'correction';

    public function label(): string
    {
        return match ($this) {
            self::OPENING => 'Ochilgan joy',
            self::SHARE => 'Buyurtmalardan',
            self::FLOOR => 'Kafolat farqi',
            self::CORRECTION => 'Tuzatish',
        };
    }
}
