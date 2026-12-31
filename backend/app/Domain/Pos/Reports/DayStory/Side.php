<?php

namespace App\Domain\Pos\Reports\DayStory;

use Brick\Math\BigNumber;
use Brick\Math\BigRational;

/**
 * One day of a Cell: how much was sold, for how much, what it cost and what was taken off it, as exact fractions. The dish
 * and the additions to it are apart: `revenue` and `cost` are the dish's alone, `additions` is what the additions brought
 * less what they cost. In the mode `revenue` nothing has a cost.
 */
final readonly class Side
{
    public BigRational $quantity;

    public BigRational $revenue;

    public BigRational $cost;

    public BigRational $discount;

    public BigRational $additions;

    public function __construct(
        BigNumber|int|string $quantity = 0,
        BigNumber|int|string $revenue = 0,
        BigNumber|int|string $cost = 0,
        BigNumber|int|string $discount = 0,
        BigNumber|int|string $additions = 0,
    ) {
        $this->quantity = BigRational::of($quantity);
        $this->revenue = BigRational::of($revenue);
        $this->cost = BigRational::of($cost);
        $this->discount = BigRational::of($discount);
        $this->additions = BigRational::of($additions);
    }

    /** What the dish brought less what it cost: without its additions, before the discount */
    public function margin(): BigRational
    {
        return $this->revenue->minus($this->cost);
    }

    /** All it brought to the day's figure */
    public function net(): BigRational
    {
        return $this->margin()->plus($this->additions)->minus($this->discount)->simplified();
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
