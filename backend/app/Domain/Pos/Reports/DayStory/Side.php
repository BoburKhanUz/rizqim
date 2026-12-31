<?php

namespace App\Domain\Pos\Reports\DayStory;

use Brick\Math\BigNumber;
use Brick\Math\BigRational;

/**
 * One day of a Cell: what was sold, for how much, what it cost and what was taken off it, as exact fractions. In the mode
 * `revenue` the cost is always zero.
 */
final readonly class Side
{
    public BigRational $quantity;

    public BigRational $revenue;

    public BigRational $cost;

    public BigRational $discount;

    public function __construct(
        BigNumber|int|string $quantity = 0,
        BigNumber|int|string $revenue = 0,
        BigNumber|int|string $cost = 0,
        BigNumber|int|string $discount = 0,
    ) {
        $this->quantity = BigRational::of($quantity);
        $this->revenue = BigRational::of($revenue);
        $this->cost = BigRational::of($cost);
        $this->discount = BigRational::of($discount);
    }

    /** What is left of the revenue after the cost, before the discount */
    public function margin(): BigRational
    {
        return $this->revenue->minus($this->cost);
    }

    public function sold(): bool
    {
        return $this->quantity->isPositive();
    }

    /** Nothing at all, or a quantity to divide the money by: not money without a quantity, nor a quantity below zero */
    public function regular(): bool
    {
        return $this->sold() || ($this->quantity->isZero() && $this->revenue->isZero() && $this->cost->isZero());
    }
}
