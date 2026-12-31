<?php

namespace App\Domain\Pos\Reports\DayStory;

use Brick\Math\BigNumber;
use Brick\Math\BigRational;

/** The orders of one channel on both days and what they took for their dishes, before the discounts. */
final readonly class ChannelTraffic
{
    public BigRational $takings;

    public BigRational $baseTakings;

    public function __construct(
        public int $orders,
        public int $baseOrders,
        BigNumber|int|string $takings,
        BigNumber|int|string $baseTakings,
    ) {
        $this->takings = BigRational::of($takings);
        $this->baseTakings = BigRational::of($baseTakings);
    }

    /** What an order was on average; null: there was none */
    public function average(): ?BigRational
    {
        return $this->orders > 0 ? $this->takings->dividedBy($this->orders)->simplified() : null;
    }

    public function baseAverage(): ?BigRational
    {
        return $this->baseOrders > 0 ? $this->baseTakings->dividedBy($this->baseOrders)->simplified() : null;
    }
}
