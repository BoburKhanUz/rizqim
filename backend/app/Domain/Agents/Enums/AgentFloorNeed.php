<?php

namespace App\Domain\Agents\Enums;

/** What a month takes for its least pay to be filled up. Each is one bar in the agents' app. */
enum AgentFloorNeed: string
{
    case PLACES = 'places';

    public function label(): string
    {
        return match ($this) {
            self::PLACES => 'Joy ochish',
        };
    }
}
