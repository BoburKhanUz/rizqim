<?php

namespace App\Domain\Pos\Reports\DayStory;

use Brick\Math\BigNumber;
use Brick\Math\BigRational;

/**
 * A Cell's dish was off sale from a moment until the branch's last sale (OffSale): how many of it were sold after the same
 * hour on the day it is compared with is the most the stop can have cost.
 */
final readonly class DishStop
{
    public BigRational $missed;

    /**
     * @param  int|null  $at  unix time; null: the whole day
     * @param  bool  $ranOut  false: it was taken off sale for another reason
     */
    public function __construct(
        public ?int $at,
        public bool $ranOut,
        BigNumber|int|string $missed,
    ) {
        $this->missed = BigRational::of($missed);
    }

    public function kind(): StoryReasonKind
    {
        return match (true) {
            $this->at === null => StoryReasonKind::NOT_ON_SALE,
            $this->ranOut => StoryReasonKind::SOLD_OUT,
            default => StoryReasonKind::TAKEN_OFF,
        };
    }
}
