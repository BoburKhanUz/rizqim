<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Enums\OrderChannel;

/**
 * The ways a dish is sold, as a restaurant's owner tells them apart: the hall, takeaway at the till, the aggregators, and
 * RIZQIM (Telegram and the mobile app are one, as in the day report's "Onlayn (RIZQIM)").
 */
enum StoryChannel: string
{
    case HALL = 'hall';
    case TAKEAWAY = 'takeaway';
    case AGGREGATOR = 'aggregator';
    case ONLINE = 'online';

    public static function of(OrderChannel $channel): self
    {
        return match ($channel) {
            OrderChannel::POS_HALL => self::HALL,
            OrderChannel::POS_TAKEAWAY => self::TAKEAWAY,
            OrderChannel::AGGREGATOR => self::AGGREGATOR,
            OrderChannel::TELEGRAM, OrderChannel::MOBILE => self::ONLINE,
        };
    }
}
