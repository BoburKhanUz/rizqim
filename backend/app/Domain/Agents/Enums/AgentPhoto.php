<?php

namespace App\Domain\Agents\Enums;

/** The two pictures of a place, each with its two columns. */
enum AgentPhoto: string
{
    case OUTSIDE = 'outside';
    case STAND = 'stand';

    public function pathColumn(): string
    {
        return $this === self::OUTSIDE ? 'photo_path' : 'stand_photo_path';
    }

    public function timeColumn(): string
    {
        return $this === self::OUTSIDE ? 'photo_at' : 'stand_photo_at';
    }
}
