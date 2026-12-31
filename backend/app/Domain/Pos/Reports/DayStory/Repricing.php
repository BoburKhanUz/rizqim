<?php

namespace App\Domain\Pos\Reports\DayStory;

use Brick\Math\BigNumber;
use Brick\Math\BigRational;

/** A Cell's menu price was changed between the two days, and how many were sold since on the day. */
final readonly class Repricing
{
    public BigRational $sold;

    public function __construct(
        public string $before,
        public string $now,
        BigNumber|int|string $sold,
    ) {
        $this->sold = BigRational::of($sold);
    }

    /** What the change brought: the step on every one sold since */
    public function effect(): BigRational
    {
        return $this->sold->multipliedBy(BigRational::of($this->now)->minus($this->before))->simplified();
    }
}
